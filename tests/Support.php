<?php

namespace Tests;

use App\Models\Competitor;
use App\Models\CompetitorLink;
use App\Models\Product;
use App\Models\SupplierCost;
use App\Models\User;
use App\Services\Settings;

/** Small builders shared by the tests. */
trait Support
{
    /** Start with a clean fake HTTP client (later Http::fake calls do not override earlier ones). */
    protected function resetHttp(): void
    {
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
    }

    protected function user(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    protected function seedCompetitors(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    protected function connectWoo(): void
    {
        $s = app(Settings::class);
        $s->set('woo.url', 'https://shop.test');
        $s->set('woo.consumer_key', 'ck_test');
        $s->set('woo.consumer_secret', 'cs_test');
    }

    protected function product(array $o = []): Product
    {
        return Product::create($o + [
            'source' => 'woo', 'woo_product_id' => random_int(1000, 99999), 'woo_type' => 'simple', 'name' => 'Apple iPhone 17 Pro Max 256GB Deep Blue',
            'slug' => 'apple-iphone-17-pro-max-smartphone-256gb-esim-version-deep-blue', 'woo_regular_price' => '4499.00', 'is_tracked' => true,
        ]);
    }

    protected function cost(Product $p, string $price = '3500', int $daysOld = 1): SupplierCost
    {
        return $p->costs()->create(['supplier_name' => 'Test supplier', 'purchase_price' => $price, 'quoted_at' => now()->subDays($daysOld)->toDateString(), 'is_current' => true]);
    }

    protected function link(Product $p, string $competitor, string $url, array $o = []): CompetitorLink
    {
        $c = Competitor::where('slug', $competitor)->firstOrFail();

        return CompetitorLink::create($o + [
            'product_id' => $p->id, 'competitor_id' => $c->id, 'url' => $url, 'canonical_url' => CompetitorLink::canonicalize($url),
            'match_status' => 'verified',
        ]);
    }

    /** Give a link a good, fresh price as if it had been checked. */
    protected function priced(CompetitorLink $l, string $price, array $o = []): CompetitorLink
    {
        $l->update($o + [
            'last_regular_price' => $price, 'last_effective_price' => $price, 'last_availability' => 'in_stock',
            'last_success_at' => now(), 'last_checked_at' => now(), 'last_status' => 'ok',
        ]);

        return $l->fresh();
    }

    protected function ldHtml(string $name, string $price, string $availability = 'InStock', string $currency = 'AED'): string
    {
        $json = json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $name, 'sku' => 'SKU1', 'brand' => ['name' => 'X'],
            'offers' => ['@type' => 'Offer', 'price' => $price, 'priceCurrency' => $currency, 'availability' => 'https://schema.org/'.$availability]]);

        return '<html><head><script type="application/ld+json">'.$json.'</script></head><body>'.str_repeat('<p>padding</p>', 2000).'</body></html>';
    }

    protected function shopifyJson(string $title, int $fils, ?int $compare = null, bool $available = true): string
    {
        return json_encode(['title' => $title, 'variants' => [['id' => 1, 'sku' => 'S1', 'barcode' => '195950638271', 'price' => $fils, 'compare_at_price' => $compare, 'available' => $available, 'title' => 'Default Title']]]);
    }
}
