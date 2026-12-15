<?php

namespace App\Console\Commands;

use App\Jobs\CheckLinkJob;
use App\Models\CompetitorLink;
use App\Services\Settings;
use Illuminate\Console\Command;

class DispatchDueChecks extends Command
{
    protected $signature = 'monitoring:dispatch-due {--limit=200}';

    protected $description = 'Queue competitor price checks that are due';

    public function handle(Settings $settings): int
    {
        if (! $settings->bool('monitoring.enabled')) {
            return self::SUCCESS;
        }
        $links = CompetitorLink::query()
            ->where('is_enabled', true)
            ->whereHas('product', fn ($q) => $q->where('is_tracked', true))
            ->whereHas('competitor', fn ($q) => $q->where('is_enabled', true)->where('driver', '!=', 'manual'))
            ->where(fn ($q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', now()))
            ->with('competitor')->orderBy('next_check_at')->limit((int) $this->option('limit'))->get();

        $perCompetitor = [];
        foreach ($links as $link) {
            $c = $link->competitor;
            if ($c->isPaused()) {
                $link->update(['next_check_at' => $c->paused_until]);

                continue;
            }
            // Spread requests to one site apart by its minimum interval.
            $n = $perCompetitor[$c->id] = ($perCompetitor[$c->id] ?? -1) + 1;
            $link->update(['next_check_at' => now()->addMinutes(15)]); // safety net until the job records the result
            CheckLinkJob::dispatch($link->id)->delay(now()->addSeconds($n * max(1, $c->min_request_interval_seconds)));
        }
        $this->info($links->count().' checks due.');

        return self::SUCCESS;
    }
}
