<?php

namespace App\Services\Monitoring;

use App\Models\Competitor;
use App\Models\CompetitorLink;
use App\Models\MonitoringLog;
use App\Models\PriceHistory;
use App\Models\User;
use App\Services\Alerts\AlertService;
use App\Services\Monitoring\Extractors\JsonLdExtractor;
use App\Services\Monitoring\Extractors\ShopifyJsonExtractor;
use App\Services\Pricing\RecommendationService;
use App\Services\Settings;
use App\Support\Money;

/** Runs one check of one competitor link and records the result. */
class PriceChecker
{
    public function __construct(
        private Fetcher $fetcher,
        private JsonLdExtractor $jsonLd,
        private ShopifyJsonExtractor $shopify,
        private ChangeDetector $changes,
        private LinkMatcher $matcher,
        private AlertService $alerts,
        private RecommendationService $recs,
        private Settings $settings,
    ) {}

    public function check(CompetitorLink $link): string
    {
        $link->loadMissing('competitor', 'product');
        $c = $link->competitor;
        if (! $this->settings->bool('monitoring.enabled') || ! $c->is_enabled || $c->driver === 'manual' || ! $link->is_enabled) {
            return 'skipped';
        }
        if ($c->isPaused()) {
            $link->update(['next_check_at' => $c->paused_until]);

            return 'paused';
        }
        $result = $this->extract($link, $c);

        return $this->record($link, $c, $result);
    }

    public function extract(CompetitorLink $link, Competitor $c): ExtractionResult
    {
        if ($c->driver === 'shopify_json') {
            $jsonUrl = ShopifyJsonExtractor::jsonUrl($link->url);
            if ($jsonUrl) {
                $r = $this->fetcher->get($c, $jsonUrl, true);
                if ($r->ok()) {
                    $x = $this->shopify->extract($r->body, ShopifyJsonExtractor::variantFromUrl($link->url));
                    $x->httpStatus = $r->status;
                    $x->durationMs = $r->durationMs;
                    if ($x->ok() || $x->status !== 'parse_failed' || str_contains((string) $x->message, 'variant')) {
                        return $x;
                    }
                } elseif (! in_array($r->outcome, ['not_found'], true)) {
                    return ExtractionResult::failed($r->outcome, (string) $r->message, $r->status, $r->durationMs);
                }
            }
        }
        $r = $this->fetcher->get($c, $link->url, false);
        if (! $r->ok()) {
            return ExtractionResult::failed($r->outcome, (string) $r->message, $r->status, $r->durationMs);
        }
        $x = $this->jsonLd->extract($r->body);
        $x->httpStatus = $r->status;
        $x->durationMs = $r->durationMs;

        return $x;
    }

    /** Saves a manual entry (a person typed the price) through the same rules. */
    public function recordManual(CompetitorLink $link, string $regular, ?string $sale, string $availability, User $user): string
    {
        $reg = Money::d($regular);
        $sal = $sale !== null && $sale !== '' ? Money::d($sale) : null;
        if ($sal && $sal->isGreaterThanOrEqualTo($reg)) {
            $sal = null;
        }
        $res = new ExtractionResult('ok', null, null, null, null, $reg, $sal, $sal ?? $reg, $link->competitor->currency, $availability);

        return $this->record($link->loadMissing('competitor', 'product'), $link->competitor, $res, 'manual', $user);
    }

    public function record(CompetitorLink $link, Competitor $c, ExtractionResult $x, string $source = 'auto', ?User $user = null): string
    {
        MonitoringLog::create([
            'competitor_link_id' => $link->id, 'competitor_id' => $c->id, 'run_at' => now(), 'outcome' => $x->ok() ? 'ok' : $x->status,
            'http_status' => $x->httpStatus, 'duration_ms' => $x->durationMs, 'message' => $x->message,
        ]);

        if ($x->ok()) {
            $problem = $this->validate($x, $c);
            if ($problem) {
                $x = ExtractionResult::failed('validation_failed', $problem, $x->httpStatus, $x->durationMs);
            }
        }
        if (! $x->ok()) {
            return $this->recordFailure($link, $c, $x, $source);
        }

        $previous = PriceHistory::where('competitor_link_id', $link->id)->where('is_suspect', false)->orderByDesc('checked_at')->orderByDesc('id')->first();
        $suspect = $this->isSuspect($previous, $x, $link);
        $change = $suspect ? 'unchanged' : $this->changes->detect($previous, $x);

        PriceHistory::create([
            'competitor_link_id' => $link->id, 'checked_at' => now(), 'source' => $source, 'entered_by' => $user?->id,
            'title' => $x->title, 'sku' => $x->sku, 'gtin' => $x->gtin,
            'regular_price' => Money::r2($x->regular), 'sale_price' => $x->sale ? Money::r2($x->sale) : null, 'effective_price' => Money::r2($x->effective),
            'currency' => $x->currency, 'availability' => $x->availability, 'change_type' => $suspect ? 'suspect' : $change,
            'previous_effective_price' => $previous?->effective_price, 'is_suspect' => $suspect,
            'http_status' => $x->httpStatus, 'duration_ms' => $x->durationMs,
        ]);

        $update = [
            'last_checked_at' => now(), 'last_status' => $suspect ? 'suspect' : 'ok', 'last_error' => $suspect ? 'The price changed a lot since the last check. It will be used once a second check confirms it, or when you confirm it.' : null,
            'consecutive_failures' => 0, 'last_source' => $source, 'next_check_at' => $this->nextCheck($link, $c, 0),
        ];
        if (! $suspect) {
            $update += [
                'last_title' => $x->title ?? $link->last_title, 'last_sku' => $x->sku, 'last_gtin' => $x->gtin,
                'last_regular_price' => Money::r2($x->regular), 'last_sale_price' => $x->sale ? Money::r2($x->sale) : null,
                'last_effective_price' => Money::r2($x->effective), 'last_availability' => $x->availability,
                'last_success_at' => now(), 'last_is_suspect' => false,
            ];
        } else {
            $update['last_is_suspect'] = true;
        }
        $link->update($update);
        if ($source === 'auto') {
            $c->update(['consecutive_failures' => 0, 'health_status' => 'healthy', 'last_success_at' => now(), 'paused_until' => null]);
            $this->alerts->resolve("competitor-blocked:{$c->id}");
        }
        $this->alerts->resolve("link-failing:{$link->id}");

        if (! $suspect) {
            $this->assessMatch($link, $x);
            $this->raiseChangeAlerts($link, $change, $x, $previous);
        }
        $this->recs->recalculate($link->product);

        return 'ok';
    }

    private function recordFailure(CompetitorLink $link, Competitor $c, ExtractionResult $x, string $source): string
    {
        $n = $link->consecutive_failures + 1;
        $link->update([
            'last_checked_at' => now(), 'last_status' => $x->status, 'last_error' => $x->message,
            'consecutive_failures' => $n, 'next_check_at' => $this->nextCheck($link, $c, $n),
        ]);
        $siteLevel = in_array($x->status, ['blocked', 'blocked_by_robots', 'timeout', 'http_error'], true);
        if ($siteLevel) {
            $cn = $c->consecutive_failures + 1;
            $upd = ['consecutive_failures' => $cn, 'last_failure_at' => now(), 'health_status' => $cn >= 3 ? 'degraded' : $c->health_status];
            if (in_array($x->status, ['blocked'], true) && $cn >= 3) {
                $hours = max(1, (int) $this->settings->get('monitoring.block_cooldown_hours', 6));
                $upd['health_status'] = 'blocked';
                $upd['paused_until'] = now()->addHours($hours);
                $this->alerts->raise('competitor_blocked', 'high', "{$c->name} is blocking automated checks",
                    "{$c->name} refused or challenged automated requests. Monitoring is paused for {$hours} hours. The block is not bypassed. You can enter {$c->name} prices by hand instead.",
                    "competitor-blocked:{$c->id}", ['competitor_id' => $c->id]);
            }
            $c->update($upd);
        }
        if ($n >= (int) $this->settings->get('alerts.failure_threshold', 5)) {
            $this->alerts->raise('monitoring_failing', 'medium', "Checks keep failing: {$link->product->name} at {$c->name}",
                (string) $x->message, "link-failing:{$link->id}", ['product_id' => $link->product_id, 'competitor_id' => $c->id, 'competitor_link_id' => $link->id]);
        }
        $this->recs->recalculate($link->product);

        return $x->status;
    }

    private function validate(ExtractionResult $x, Competitor $c): ?string
    {
        if ($x->effective === null || ! $x->effective->isPositive()) {
            return 'No valid price was found.';
        }
        if ($x->effective->isGreaterThan(5000000)) {
            return 'The price looks wrong (too large).';
        }
        if (strtoupper($x->currency) !== strtoupper($c->currency)) {
            return "The page prices in {$x->currency} but {$c->name} is set to {$c->currency}. Prices in other currencies are not used.";
        }

        return null;
    }

    private function isSuspect(?PriceHistory $previous, ExtractionResult $x, CompetitorLink $link): bool
    {
        if (! $previous || (float) $previous->effective_price <= 0) {
            return false;
        }
        $limit = (float) $this->settings->get('monitoring.suspect_change_percent', 40);
        $change = abs((float) (string) $x->effective - (float) $previous->effective_price) / (float) $previous->effective_price * 100;
        if ($change <= $limit) {
            return false;
        }
        // A second check that shows the same new price confirms it.
        $lastSuspect = PriceHistory::where('competitor_link_id', $link->id)->where('is_suspect', true)->where('id', '>', $previous->id)->latest('id')->first();

        return ! ($lastSuspect && $lastSuspect->effective_price == Money::r2($x->effective));
    }

    private function nextCheck(CompetitorLink $link, Competitor $c, int $failures): \Illuminate\Support\Carbon
    {
        $interval = (int) ($link->check_interval_minutes ?: $c->check_interval_minutes ?: 360);
        if ($failures > 0) {
            $interval = min($interval, 15 * (2 ** min($failures - 1, 6))); // 15, 30, 60 ... minutes, never past the normal interval
        }
        $jitter = random_int(0, max(1, (int) ($interval * 0.05)));

        return now()->addMinutes($interval + $jitter);
    }

    private function assessMatch(CompetitorLink $link, ExtractionResult $x): void
    {
        $p = $link->product;
        $ours = $p->name.' '.str_replace('-', ' ', (string) $p->slug);
        $theirs = ($x->title ?? '').' '.LinkMatcher::urlText($link->url);
        $a = $this->matcher->assess($ours, $theirs);
        $note = implode(' ', $a['notes']);
        if ($link->matched_by !== null) {
            // a person decided; only a hard conflict can pull a verified match back for review
            if ($link->match_status === 'verified' && $a['status'] === 'mismatched') {
                $link->update(['match_status' => 'needs_review', 'match_notes' => 'Automatic check found a conflict: '.$note]);
            }

            return;
        }
        $link->update(['match_status' => $a['status'], 'match_notes' => $note]);
    }

    private function raiseChangeAlerts(CompetitorLink $link, string $change, ExtractionResult $x, ?PriceHistory $prev): void
    {
        $p = $link->product;
        $c = $link->competitor;
        $refs = ['product_id' => $p->id, 'competitor_id' => $c->id, 'competitor_link_id' => $link->id];
        $new = Money::fmt($x->effective);
        if ($change === 'unavailable') {
            $this->alerts->raise('unavailable', 'medium', "{$c->name} is out of stock: {$p->name}", null, "unavailable:{$link->id}", $refs);
        } elseif ($change === 'back_in_stock') {
            $this->alerts->resolve("unavailable:{$link->id}");
            $this->alerts->raise('back_in_stock', 'info', "{$c->name} has {$p->name} back in stock (AED {$new})", null, "back:{$link->id}:".now()->format('Ymd'), $refs);
        } elseif (in_array($change, ['increase', 'decrease'], true) && $prev) {
            $diff = abs((float) (string) $x->effective - (float) $prev->effective_price);
            $pct = $diff / max(0.01, (float) $prev->effective_price) * 100;
            if ($diff >= (float) $this->settings->get('alerts.change_amount', 50) || $pct >= (float) $this->settings->get('alerts.change_percent', 2)) {
                $word = $change === 'decrease' ? 'dropped' : 'rose';
                $this->alerts->raise('price_'.$change, $change === 'decrease' ? 'medium' : 'info',
                    "{$c->name} {$word} the price of {$p->name}",
                    "AED ".Money::fmt($prev->effective_price)." to AED {$new}.", "price:{$link->id}:".now()->format('YmdH'), $refs);
            }
        } elseif ($change === 'promo_started') {
            $this->alerts->raise('promo_started', 'info', "{$c->name} started a promotion on {$p->name}", "Now AED {$new}.", "promo:{$link->id}:".now()->format('Ymd'), $refs);
        }
    }
}
