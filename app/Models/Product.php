<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [ 'woo_regular_price' => 'decimal:2', 'woo_sale_price' => 'decimal:2', 'manual_price' => 'decimal:2','is_tracked' => 'boolean', 'last_synced_at' => 'datetime'];
    }

    public function links(): HasMany
    {
        return $this->hasMany(CompetitorLink::class);
    }

    public function costs(): HasMany
    {
        return $this->hasMany(SupplierCost::class);
    }

    public function currentCost(): HasOne
    {
        return $this->hasOne(SupplierCost::class)->where('is_current', true)->latestOfMany('quoted_at');
    }

    public function recommendation(): HasOne
    {
        return $this->hasOne(Recommendation::class)->whereNull('superseded_at')->latestOfMany();
    }

    /** The price a customer pays right now in WooCommerce. */
    public function wooPrice(): ?string
    {
        if ($this->woo_sale_price !== null && (float) $this->woo_sale_price > 0) {
            return (string) $this->woo_sale_price;
        }

        return $this->woo_regular_price !== null ? (string) $this->woo_regular_price : null;
    }

    public function hasSale(): bool
    {
        return $this->woo_sale_price !== null && (float) $this->woo_sale_price > 0;
    }

    public function isVariation(): bool
    {
        return $this->woo_variation_id !== null;
    }
}
