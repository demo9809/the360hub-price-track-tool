<?php

namespace App\Services\Woo;

use App\Models\Product;
use App\Services\Pricing\RecommendationService;

/** Adds WooCommerce products to tracking and keeps only those products fresh. */
class ProductTracker
{
    public function __construct(private WooClient $woo, private RecommendationService $recs) {}

    /** @param array $w a normalised WooCommerce product, or a variation with 'parent' */
    public function track(array $w, ?array $parent = null): Product
    {
        $isVar = $parent !== null;
        $name = $w['name'];
        if ($isVar) {
            $suffix = trim(implode(', ', array_map(fn ($a) => trim(explode(':', $a, 2)[1] ?? $a), $w['attributes'] ?? [])));
            $name = $parent['name'].($suffix ? ' - '.$suffix : '');
        }
        $p = Product::firstOrNew(['woo_product_id' => $isVar ? $parent['id'] : $w['id'], 'woo_variation_id' => $isVar ? $w['id'] : null]);
        $p->fill([
            'source' => 'woo', 'woo_type' => $isVar ? 'variation' : $w['type'], 'name' => $name,
            'sku' => $w['sku'] ?: null, 'slug' => $isVar ? $parent['slug'] : $w['slug'],
            'permalink' => $w['permalink'] ?: ($parent['permalink'] ?? null),
            'category' => $w['category'] ?? ($parent['category'] ?? null), 'brand' => $w['brand'] ?? ($parent['brand'] ?? null),
            'woo_regular_price' => $w['regular'], 'woo_sale_price' => $w['sale'],
            'woo_stock_status' => $w['stock'], 'woo_status' => $w['status'], 'is_tracked' => true, 'last_synced_at' => now(),
        ]);
        if (! $p->exists) {
            $p->original_name = $name;
        }
        $p->save();

        return $p;
    }

    /** Refresh prices of tracked products only. Returns [updated, failed, messages]. */
    public function syncTracked(): array
    {
        $updated = 0;
        $failed = 0;
        $messages = [];
        foreach (Product::where('is_tracked', true)->where('source', 'woo')->get() as $p) {
            try {
                $w = $this->woo->fetchFor($p);
            } catch (WooException $e) {
                $failed++;
                $messages[] = "{$p->name}: ".$e->getMessage();

                continue;
            }
            if ($w === null) {
                $p->update(['woo_status' => 'missing', 'last_synced_at' => now()]);
                $messages[] = "{$p->name} no longer exists in WooCommerce.";

                continue;
            }
            $before = [$p->woo_regular_price, $p->woo_sale_price];
            $p->update([
                'woo_regular_price' => $w['regular'], 'woo_sale_price' => $w['sale'], 'woo_stock_status' => $w['stock'],
                'woo_status' => $w['status'], 'last_synced_at' => now(),
            ]);
            $updated++;
            if ($before !== [$p->woo_regular_price, $p->woo_sale_price]) {
                $this->recs->recalculate($p->fresh());
            }
        }

        return [$updated, $failed, $messages];
    }
}
