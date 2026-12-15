<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\Woo\ProductTracker;
use App\Services\Woo\WooClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support;
use Tests\TestCase;

class WooTrackingTest extends TestCase
{
    use RefreshDatabase, Support;

    private function woo(string $id, string $regular, string $name = 'Sony PlayStation 5 Pro', string $type = 'simple'): array
    {
        return ['id' => (int) $id, 'name' => $name, 'slug' => 'ps5-'.$id, 'type' => $type, 'status' => 'publish', 'regular_price' => $regular, 'sale_price' => '', 'stock_status' => 'instock', 'sku' => 'SKU'.$id,
            'permalink' => 'https://shop.test/product/ps5-'.$id.'/', 'categories' => [['name' => 'Gaming']], 'attributes' => []];
    }

    public function test_the_connection_test_explains_problems_in_plain_words(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post('/settings-test-woo')->assertSessionHas('error');
        $this->connectWoo();
        $this->resetHttp();
        Http::fake(['shop.test/*' => Http::response(['code' => 'x'], 401)]);
        $this->assertFalse(app(WooClient::class)->test()['ok']);
        $this->assertStringContainsString('refused the API keys', app(WooClient::class)->test()['message']);
        $this->resetHttp();
        Http::fake(['shop.test/*' => Http::response([$this->woo('1', '10')], 200, ['X-WP-Total' => '812'])]);
        $res = app(WooClient::class)->test();
        $this->assertTrue($res['ok']);
        $this->assertSame(812, $res['total']);
    }

    public function test_searching_and_picking_a_product_tracks_only_that_product(): void
    {
        $this->connectWoo();
        $m = $this->user('manager');
        $this->resetHttp();
        Http::fake([
            'shop.test/wp-json/wc/v3/products/900' => Http::response($this->woo('900', '2599.00')),
            'shop.test/wp-json/wc/v3/products*' => Http::response([$this->woo('900', '2599.00'), $this->woo('901', '999.00', 'Other product')]),
        ]);
        $this->actingAs($m)->get('/products-add?q=ps5')->assertOk()->assertSee('Sony PlayStation 5 Pro');
        $this->assertSame(0, Product::count(), 'searching adds nothing');
        $this->actingAs($m)->post('/products/track', ['woo_id' => 900])->assertRedirect();
        $this->assertSame(1, Product::count());
        $p = Product::first();
        $this->assertSame(900, $p->woo_product_id);
        $this->assertSame('2599.00', $p->woo_regular_price);
        $this->assertTrue($p->is_tracked);
    }

    public function test_a_variation_is_tracked_with_a_readable_name(): void
    {
        $this->connectWoo();
        $this->resetHttp();
        $parent = $this->woo('700', '', 'Samsung Galaxy S26 Ultra', 'variable');
        $var = ['id' => 701, 'parent_id' => 700, 'regular_price' => '4999', 'sale_price' => '', 'stock_status' => 'instock', 'status' => 'publish', 'sku' => 'V1', 'permalink' => '', 'attributes' => [['name' => 'Storage', 'option' => '512GB'], ['name' => 'Colour', 'option' => 'Black']]];
        Http::fake(['shop.test/wp-json/wc/v3/products/700/variations/701' => Http::response($var), 'shop.test/wp-json/wc/v3/products/700' => Http::response($parent)]);
        $this->actingAs($this->user('manager'))->post('/products/track', ['woo_id' => 700, 'variation_id' => 701])->assertRedirect();
        $p = Product::first();
        $this->assertSame(701, $p->woo_variation_id);
        $this->assertSame('Samsung Galaxy S26 Ultra - 512GB, Black', $p->name);
    }

    public function test_tracking_the_same_product_twice_does_not_duplicate_it(): void
    {
        $this->connectWoo();
        $this->resetHttp();
        Http::fake(['shop.test/wp-json/wc/v3/products/900' => Http::response($this->woo('900', '2599.00'))]);
        $m = $this->user('manager');
        $this->actingAs($m)->post('/products/track', ['woo_id' => 900]);
        $this->actingAs($m)->post('/products/track', ['woo_id' => 900]);
        $this->assertSame(1, Product::count());
    }

    public function test_the_refresh_only_touches_tracked_products_and_never_loads_the_whole_catalogue(): void
    {
        $this->connectWoo();
        $tracked = $this->product(['woo_product_id' => 900]);
        $stopped = $this->product(['woo_product_id' => 901, 'is_tracked' => false, 'woo_regular_price' => '100.00']);
        $this->resetHttp();
        Http::fake(['shop.test/wp-json/wc/v3/products/900' => Http::response($this->woo('900', '4111.00'))]);
        [$updated, $failed] = app(ProductTracker::class)->syncTracked();
        $this->assertSame([1, 0], [$updated, $failed]);
        $this->assertSame('4111.00', $tracked->fresh()->woo_regular_price);
        $this->assertSame('100.00', $stopped->fresh()->woo_regular_price);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/products/900'));
    }

    public function test_a_product_deleted_in_woocommerce_is_marked_missing_not_deleted(): void
    {
        $this->connectWoo();
        $p = $this->product(['woo_product_id' => 900]);
        $this->resetHttp();
        Http::fake(['shop.test/*' => Http::response(['code' => 'woocommerce_rest_product_invalid_id'], 404)]);
        app(ProductTracker::class)->syncTracked();
        $this->assertSame('missing', $p->fresh()->woo_status);
        $this->assertSame(1, Product::count());
    }
}
