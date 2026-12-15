<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceSyncLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [ 'old_price' => 'decimal:2', 'new_price' => 'decimal:2','safety_checks' => 'array', 'request_payload' => 'array', 'created_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Price sync logs are append-only.'));
        static::deleting(fn () => throw new \LogicException('Price sync logs are append-only.'));
    }
}
