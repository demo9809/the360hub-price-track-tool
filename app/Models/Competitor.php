<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Competitor extends Model
{
    public const DRIVERS = [
        'shopify_json' => 'Shopify store (product JSON)',
        'json_ld' => 'Page structured data (JSON-LD)',
        'manual' => 'Manual entry only',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean', 'include_in_pricing' => 'boolean',
            'paused_until' => 'datetime', 'last_success_at' => 'datetime', 'last_failure_at' => 'datetime',
        ];
    }

    public function links(): HasMany
    {
        return $this->hasMany(CompetitorLink::class);
    }

    public function host(): string
    {
        return strtolower((string) parse_url($this->base_url, PHP_URL_HOST));
    }

    public function isPaused(): bool
    {
        return $this->paused_until !== null && $this->paused_until->isFuture();
    }
}
