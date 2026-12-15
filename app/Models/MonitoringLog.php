<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitoringLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['run_at' => 'datetime'];
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(CompetitorLink::class, 'competitor_link_id');
    }
}
