<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitorLink extends Model
{
    public const MATCH = ['verified' => 'Verified', 'high_confidence' => 'High confidence', 'needs_review' => 'Needs review', 'mismatched' => 'Mismatched'];

    protected $guarded = [];

    protected $attributes = ['is_enabled' => true];

    protected function casts(): array
    {
        return [ 'last_regular_price' => 'decimal:2', 'last_sale_price' => 'decimal:2', 'last_effective_price' => 'decimal:2',
            'is_enabled' => 'boolean', 'last_is_suspect' => 'boolean',
            'last_checked_at' => 'datetime', 'last_success_at' => 'datetime', 'next_check_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(PriceHistory::class)->orderByDesc('checked_at');
    }

    /** Removes tracking parameters and fragments so duplicate links can be found. */
    public static function canonicalize(string $url): string
    {
        $url = trim($url);
        $p = parse_url($url);
        if (! $p || empty($p['host'])) {
            return strtolower($url);
        }
        $path = rtrim($p['path'] ?? '/', '/');
        $query = '';
        if (! empty($p['query'])) {
            parse_str($p['query'], $q);
            $keep = array_intersect_key($q, array_flip(['variant']));
            if ($keep) {
                $query = '?'.http_build_query($keep);
            }
        }

        return strtolower(($p['scheme'] ?? 'https').'://'.preg_replace('/^www\./', '', $p['host'])).$path.$query;
    }
}
