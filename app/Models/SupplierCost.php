<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierCost extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [ 'purchase_price' => 'decimal:2', 'shipping_cost' => 'decimal:2', 'other_cost' => 'decimal:2','quoted_at' => 'date', 'valid_until' => 'date', 'is_current' => 'boolean'];
    }

    public function total(): string
    {
        return (string) \App\Support\Money::d($this->purchase_price)->plus($this->shipping_cost)->plus($this->other_cost);
    }

    public function ageDays(): int
    {
        return (int) $this->quoted_at->startOfDay()->diffInDays(now()->startOfDay(), true);
    }
}
