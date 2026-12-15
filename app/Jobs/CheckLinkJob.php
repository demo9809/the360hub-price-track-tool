<?php

namespace App\Jobs;

use App\Models\CompetitorLink;
use App\Services\Monitoring\PriceChecker;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class CheckLinkJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public int $uniqueFor = 600;

    public function __construct(public int $linkId) {}

    public function uniqueId(): string
    {
        return (string) $this->linkId;
    }

    public function handle(PriceChecker $checker): void
    {
        $link = CompetitorLink::with('competitor', 'product')->find($this->linkId);
        if (! $link || ! $link->product->is_tracked) {
            return;
        }
        // One request per site per interval, even with several workers.
        $wait = max(1, (int) $link->competitor->min_request_interval_seconds);
        if (! Cache::add('competitor-rate:'.$link->competitor_id, 1, $wait)) {
            $this->release($wait + random_int(1, 5));

            return;
        }
        try {
            $checker->check($link);
        } catch (\Throwable $e) {
            // One broken link must never stop the others.
            report($e);
            $link->update(['last_checked_at' => now(), 'last_status' => 'error', 'last_error' => 'Unexpected error: '.mb_substr($e->getMessage(), 0, 300), 'next_check_at' => now()->addMinutes(30)]);
        }
    }
}
