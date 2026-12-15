<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\PriceSyncLog;
use App\Models\Product;
use App\Services\Pricing\RecommendationService;
use App\Services\Publishing\Publisher;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support;
use Tests\TestCase;

class PublishTest extends TestCase
{
    use RefreshDatabase, Support;

    /** @var array<int,array> requests that changed something in WooCommerce */
    private array $writes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCompetitors();
        $this->connectWoo();
    }

    /** A tiny fake WooCommerce store that remembers the price it was given. */
    private function fakeWoo(int $id, string $regular, string $sale = '', ?int $variation = null, int $putStatus = 200): void
    {
        $this->resetHttp();
        $this->writes = [];
        $state = ['regular_price' => $regular, 'sale_price' => $sale];
        $path = $variation ? "products/{$id}/variations/{$variation}" : "products/{$id}";
        Http::fake([
            "shop.test/wp-json/wc/v3/{$path}" => function ($request) use (&$state, $id, $variation, $putStatus) {
                if ($request->method() === 'PUT') {
                    $this->writes[] = ['url' => $request->url(), 'body' => $request->data()];
                    if ($putStatus !== 200) {
                        return Http::response(['message' => 'Sorry, you cannot edit this'], $putStatus);
                    }
                    $state = array_merge($state, $request->data());
                }

                return Http::response($state + ['id' => $variation ?: $id, 'name' => 'Apple iPhone 17 Pro Max 256GB', 'slug' => 'iphone', 'type' => $variation ? 'variation' : 'simple', 'status' => 'publish', 'stock_status' => 'instock', 'price' => $state['regular_price']]);
            },
        ]);
    }

    private function setup3(array $product = [], string $cost = '3500'): Product
    {
        $p = $this->product($product + ['woo_product_id' => 501]);
        $this->cost($p, $cost);
        foreach ([['virgin-megastore', '4300', 'a'], ['ecity', '4350', 'b'], ['jumbo', '4400', 'c']] as [$slug, $price, $k]) {
            $l = $this->link($p, $slug, "https://example-{$k}.test/p/{$k}");
            $this->priced($l, $price);
        }
        app(RecommendationService::class)->recalculate($p);

        return $p->fresh();
    }

    public function test_a_good_price_is_written_to_woocommerce_and_logged(): void
    {
        $p = $this->setup3();
        $this->fakeWoo(501, '4499.00');
        $rec = $p->recommendation;
        $this->assertNotNull($rec->recommended_price);
        $log = app(Publisher::class)->publish($p, (string) $rec->recommended_price, $this->user('manager'), $rec);
        $this->assertSame('success', $log->status);
        $this->assertCount(1, $this->writes);
        $this->assertSame(['regular_price' => $rec->recommended_price], $this->writes[0]['body']);
        $this->assertSame('published', Approval::first()->status);
        $this->assertSame($rec->recommended_price, $p->fresh()->woo_regular_price);
        $this->assertSame(1, PriceSyncLog::count());
    }

    public function test_a_price_below_the_minimum_is_blocked_and_nothing_is_sent(): void
    {
        $p = $this->setup3();
        $this->fakeWoo(501, '4499.00');
        $log = app(Publisher::class)->publish($p, '3000', $this->user('manager'), $p->recommendation);
        $this->assertSame('blocked', $log->status);
        $this->assertCount(0, $this->writes);
        $this->assertSame('blocked', Approval::first()->status);
        $this->assertContains('min', collect($log->safety_checks)->where('passed', false)->pluck('key')->all());
    }

    public function test_only_an_admin_with_a_reason_can_override_a_soft_check(): void
    {
        $p = $this->setup3();
        $this->fakeWoo(501, '4499.00');
        $manager = app(Publisher::class)->publish($p, '3600', $this->user('manager'), $p->recommendation, true, 'clearance');
        $this->assertSame('blocked', $manager->status, 'a manager cannot override');

        $noReason = app(Publisher::class)->publish($p, '3600', $this->user('admin'), $p->recommendation, true, '');
        $this->assertSame('blocked', $noReason->status, 'an override needs a reason');
        $this->assertCount(0, $this->writes);

        $this->fakeWoo(501, '4499.00');
        $big = app(Publisher::class)->publish($p, '3600', $this->user('admin'), $p->recommendation, true, 'Clearance sale approved by the owner');
        $this->assertSame('success', $big->status);
        $this->assertTrue((bool) Approval::latest('id')->first()->override_used);
    }

    public function test_emergency_stop_blocks_everyone_even_with_override(): void
    {
        $p = $this->setup3();
        $this->fakeWoo(501, '4499.00');
        app(Settings::class)->set('publish.emergency_stop', true);
        $log = app(Publisher::class)->publish($p, '4345', $this->user('admin'), $p->recommendation, true, 'urgent');
        $this->assertSame('blocked', $log->status);
        $this->assertCount(0, $this->writes);
    }

    public function test_a_price_changed_in_woocommerce_since_the_recommendation_blocks_publishing(): void
    {
        $p = $this->setup3();
        $this->fakeWoo(501, '4600.00'); // somebody changed it in the shop
        $log = app(Publisher::class)->publish($p, '4345', $this->user('admin'), $p->recommendation, true, 'try');
        $this->assertSame('blocked', $log->status);
        $this->assertContains('drift', collect($log->safety_checks)->where('passed', false)->pluck('key')->all());
        $this->assertCount(0, $this->writes);
    }

    public function test_a_store_that_cannot_be_read_blocks_publishing(): void
    {
        $p = $this->setup3();
        $this->resetHttp();
        Http::fake(['shop.test/*' => Http::response(['message' => 'down'], 500)]);
        $log = app(Publisher::class)->publish($p, '4345', $this->user('admin'), $p->recommendation, true, 'try');
        $this->assertSame('blocked', $log->status);
        $this->assertContains('fresh_live', collect($log->safety_checks)->where('passed', false)->pluck('key')->all());
    }

    public function test_an_old_supplier_cost_blocks_publishing(): void
    {
        $p = $this->setup3();
        $p->costs()->update(['quoted_at' => now()->subDays(30)->toDateString()]);
        $this->fakeWoo(501, '4499.00');
        $log = app(Publisher::class)->publish($p->fresh(), '4345', $this->user('manager'), null);
        $this->assertSame('blocked', $log->status);
        $this->assertContains('cost', collect($log->safety_checks)->where('passed', false)->pluck('key')->all());
    }

    public function test_when_a_sale_price_is_active_the_sale_price_is_the_one_changed(): void
    {
        $p = $this->setup3();
        $p->update(['woo_sale_price' => '4399.00']);
        app(RecommendationService::class)->recalculate($p->fresh());
        $this->fakeWoo(501, '4499.00', '4399.00');
        $log = app(Publisher::class)->publish($p->fresh(), '4345', $this->user('manager'), $p->fresh()->recommendation);
        $this->assertSame('success', $log->status);
        $this->assertSame(['sale_price' => '4345.00'], $this->writes[0]['body']);
        $this->assertSame('sale_price', $log->field_written);
    }

    public function test_a_variation_is_written_through_the_variation_endpoint(): void
    {
        $p = $this->setup3(['woo_variation_id' => 77, 'woo_type' => 'variation']);
        $this->fakeWoo(501, '4499.00', '', 77);
        $log = app(Publisher::class)->publish($p, '4345', $this->user('manager'), $p->recommendation);
        $this->assertSame('success', $log->status);
        $this->assertStringContainsString('/products/501/variations/77', $this->writes[0]['url']);
    }

    public function test_a_refusal_from_woocommerce_is_recorded_as_failed(): void
    {
        $p = $this->setup3();
        $this->fakeWoo(501, '4499.00', '', null, 401);
        $log = app(Publisher::class)->publish($p, '4345', $this->user('manager'), $p->recommendation);
        $this->assertSame('failed', $log->status);
        $this->assertSame('failed', Approval::first()->status);
        $this->assertSame('4499.00', $p->fresh()->woo_regular_price, 'our copy is not changed when the shop refused');
    }

    public function test_the_log_cannot_be_edited_afterwards(): void
    {
        $p = $this->setup3();
        $this->fakeWoo(501, '4499.00');
        $log = app(Publisher::class)->publish($p, '4345', $this->user('manager'), $p->recommendation);
        $this->expectException(\LogicException::class);
        $log->update(['new_price' => '1']);
    }

    public function test_through_the_website_a_viewer_cannot_publish_but_a_manager_can(): void
    {
        $p = $this->setup3();
        $this->fakeWoo(501, '4499.00');
        $payload = ['price' => '4345', 'recommendation_id' => $p->recommendation->id];
        $this->actingAs($this->user('viewer'))->post(route('publish', $p), $payload)->assertForbidden();
        $this->assertCount(0, $this->writes);
        $this->actingAs($this->user('manager'))->post(route('publish', $p), $payload)->assertSessionHas('ok');
        $this->assertCount(1, $this->writes);
    }
}
