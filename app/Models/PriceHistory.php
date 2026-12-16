<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only. A recorded price is never changed or removed. */
class PriceHistory extends Model
{
    public $timestamps = false;

    protected $table = 'price_history';

    protected $guarded = [];

    protected function casts(): array
    {
        return [ 'regular_price' => 'decimal:2', 'sale_price' => 'decimal:2', 'effective_price' => 'decimal:2', 'previous_effective_price' => 'decimal:2','checked_at' => 'datetime', 'is_suspect' => 'boolean'];
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(CompetitorLink::class, 'competitor_link_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Price history is append-only.'));
        static::deleting(fn () => throw new \LogicException('Price history is append-only.'));
    }
}
