<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CompetitorLink;
use App\Services\Monitoring\PriceChecker;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The "Check prices now" button. The page calls this again and again, and each call checks at most
 * one link per competitor, so a site is never hit faster than its polite interval.
 */
class CheckNowController extends Controller
{
    private function pending(Carbon $since)
    {
        return CompetitorLink::query()
            ->where('is_enabled', true)
            ->whereHas('product', fn ($q) => $q->where('is_tracked', true))
            ->whereHas('competitor', fn ($q) => $q->where('is_enabled', true)->where('driver', '!=', 'manual')
                ->where(fn ($p) => $p->whereNull('paused_until')->orWhere('paused_until', '<=', now())))
            ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<', $since));
    }

    public function batch(Request $r, PriceChecker $checker)
    {
        @set_time_limit(120);
        $started = ! $r->filled('since');
        $since = $started ? now() : Carbon::parse((string) $r->input('since'));
        if ($started) {
            ActivityLog::record('check_now_started');
        }
        $total = $started ? (clone $this->pending($since))->count() : (int) $r->input('total');

        $ok = $failed = 0;
        $wait = 2;
        $picked = $this->pending($since)->with('competitor')->orderBy('id')->get()->groupBy('competitor_id')->map->first();
        foreach ($picked as $link) {
            $wait = max($wait, (int) $link->competitor->min_request_interval_seconds);
            try {
                $o = $checker->check($link);
            } catch (\Throwable $e) {
                report($e);
                $o = 'error';
            }
            $o === 'ok' ? $ok++ : $failed++;
            // Whatever happened, this link has had its turn in this run.
            if (! $link->fresh()->last_checked_at || $link->fresh()->last_checked_at < $since) {
                $link->update(['last_checked_at' => now()]);
            }
        }
        $remaining = $this->pending($since)->count();

        return response()->json([
            'since' => $since->toIso8601String(), 'total' => $total, 'remaining' => $remaining,
            'ok' => $ok, 'failed' => $failed, 'wait' => $wait, 'finished' => $remaining === 0,
        ]);
    }
}
