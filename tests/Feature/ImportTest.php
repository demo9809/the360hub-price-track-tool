<?php

namespace Tests\Feature;

use App\Models\CompetitorLink;
use App\Models\ImportBatch;
use App\Models\Product;
use App\Services\Import\ImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\Support;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase, Support;

    private const FILE = __DIR__.'/../../docs/reference/PRODUCT - Competitor Links.xlsx';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCompetitors();
    }

    public function test_the_real_spreadsheet_is_read_and_the_sharaf_column_is_ignored(): void
    {
        $parsed = app(ImportService::class)->parse(self::FILE, 'xlsx');
        $this->assertCount(21, $parsed['rows']);
        $this->assertStringContainsStringIgnoringCase('sharaf', implode(' ', $parsed['notes']));
        $links = collect($parsed['rows'])->flatMap(fn ($r) => array_filter($r['links']))->count();
        $this->assertSame(43, $links, '14 Ecity + 15 Virgin + 14 Jumbo links');
        foreach ($parsed['rows'] as $r) {
            $this->assertSame([], $r['errors'], 'row '.$r['row']);
        }
    }

    public function test_upload_preview_and_commit_without_woocommerce_adds_products_by_name_and_links_for_review(): void
    {
        $admin = $this->user('manager');
        $file = new UploadedFile(self::FILE, 'links.xlsx', null, null, true);
        $res = $this->actingAs($admin)->post(route('import.upload'), ['file' => $file]);
        $batch = ImportBatch::firstOrFail();
        $res->assertRedirect(route('import.preview', $batch));
        $this->actingAs($admin)->get(route('import.preview', $batch))->assertOk()->assertSeeText('was ignored', false);

        $rows = [];
        foreach ($batch->rows as $i => $r) {
            $rows[$i] = ['include' => 1, 'name' => $r['name'], 'thehub_url' => $r['thehub_url'], 'links' => $r['links']];
        }
        $this->actingAs($admin)->post(route('import.commit', $batch), ['rows' => $rows])->assertRedirect();
        $this->assertSame(21, Product::count());
        $this->assertSame(43, CompetitorLink::count());
        $this->assertSame(43, CompetitorLink::where('match_status', 'needs_review')->count(), 'nothing from a spreadsheet is trusted until checked');
        $this->assertSame('committed', $batch->fresh()->status);

        // a second commit is refused
        $this->actingAs($admin)->post(route('import.commit', $batch), ['rows' => $rows])->assertStatus(409);
    }

    public function test_commit_links_products_to_woocommerce_when_it_is_connected(): void
    {
        $this->connectWoo();
        $this->resetHttp();
        Http::fake(['shop.test/wp-json/wc/v3/products*' => Http::response([[
            'id' => 900, 'name' => 'Apple iPhone 17 Pro Max 256GB', 'slug' => 'apple-iphone-17-pro-max', 'type' => 'simple', 'status' => 'publish',
            'regular_price' => '4499', 'sale_price' => '', 'stock_status' => 'instock', 'permalink' => 'https://shop.test/p/x',
        ]])]);
        $svc = app(ImportService::class);
        $rows = $svc->validateRows([[
            'row' => 2, 'category' => 'Phones', 'name' => 'iPhone 17 Pro Max', 'thehub_url' => 'https://shop.test/product/apple-iphone-17-pro-max/',
            'links' => [], 'include' => true,
        ]]);
        $res = $svc->commit($rows);
        $this->assertSame(1, $res['products']);
        $p = Product::first();
        $this->assertSame(900, $p->woo_product_id);
        $this->assertSame('woo', $p->source);
        $this->assertSame('4499.00', $p->woo_regular_price);
    }

    public function test_a_link_to_the_wrong_website_is_rejected(): void
    {
        $svc = app(ImportService::class);
        $ecity = \App\Models\Competitor::where('slug', 'ecity')->first();
        $rows = $svc->validateRows([[
            'row' => 2, 'category' => '', 'name' => 'X', 'thehub_url' => '', 'links' => [$ecity->id => 'https://www.jumbo.ae/p/1'], 'include' => true,
        ]]);
        $this->assertNotEmpty($rows[0]['errors']);
        $this->assertSame('wrong_site', $rows[0]['link_status'][$ecity->id]);
    }
}
