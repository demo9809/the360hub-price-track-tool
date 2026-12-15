<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Recommendation extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [ 'current_price' => 'decimal:2', 'cost_total' => 'decimal:2', 'minimum_price' => 'decimal:2', 'market_lowest' => 'decimal:2', 'market_median' => 'decimal:2', 'market_average' => 'decimal:2', 'market_highest' => 'decimal:2', 'recommended_price' => 'decimal:2', 'expected_profit' => 'decimal:2', 'expected_fee' => 'decimal:2','tags' => 'array', 'warnings' => 'array', 'inputs' => 'array', 'calculated_at' => 'datetime', 'superseded_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
