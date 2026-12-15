<?php

namespace App\Services\Pricing;

use App\Models\CompetitorLink;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\Recommendation;
use App\Models\SupplierCost;
use App\Services\Alerts\AlertService;
use App\Services\Settings;
use App\Support\Money;
use Brick\Math\BigDecimal;

/** Gathers the facts for a product, runs the engine and stores an explained recommendation. */
class RecommendationService
{
    public function __construct(private PricingEngine $engine, private Settings $s, private AlertService $alerts) {}

    /** @return array{input:PricingInput,links:array,cost:?SupplierCost} */
    public function build(Product $p): array
    {
        $s = $this->s;
        $links = $p->links()->with('competitor')->get();
        $market = [];
        $rows = [];
        $excluded = 0;
        $review = false;
        $acceptHigh = $s->bool('pricing.accept_high_confidence');
        $freshHours = (int) $s->get('monitoring.fresh_hours', 24);
        foreach ($links as $l) {
            $reason = $this->excludeReason($l, $acceptHigh, $freshHours);
            if (in_array($l->match_status, ['needs_review'], true) && $l->is_enabled) {
                $review = true;
            }
            $price = $s->bool('pricing.use_regular_price') ? $l->last_regular_price : $l->last_effective_price;
            $rows[] = [
                'link_id' => $l->id, 'competitor' => $l->competitor->name, 'price' => $price !== null ? (string) $price : null,
                'used' => $reason === null, 'reason' => $reason,
            ];
            if ($reason === null) {
                $market[] = Money::d($price);
            } elseif ($l->is_enabled && $l->competitor->is_enabled) {
                $excluded++;
            }
        }

        $cost = $p->costs()->where('is_current', true)->orderByDesc('quoted_at')->orderByDesc('id')->first();
        $costTotal = $cost ? Money::d($cost->total()) : null;
        $age = $cost ? $cost->ageDays() : null;
        if ($cost && $cost->valid_until && $cost->valid_until->isPast()) {
            $age = max($age, (int) $s->get('pricing.cost_max_age_days', 7) + 1);
        }
        $current = Money::dOrNull($p->wooPrice());
        $vat = $s->bool('pricing.prices_include_vat') ? Money::d($s->get('pricing.vat_rate')) : BigDecimal::zero();
        $floor = Money::dOrNull($s->string('pricing.price_floor'));
        $ceil = Money::dOrNull($s->string('pricing.price_ceiling'));

        $tags = [];
        if (PriceHistory::whereIn('competitor_link_id', $links->pluck('id'))->where('change_type', 'decrease')->where('checked_at', '>=', now()->subDay())->exists()) {
            $tags[] = 'Competitor Price Dropped';
        }
        if (PriceHistory::whereIn('competitor_link_id', $links->pluck('id'))->where('change_type', 'increase')->where('checked_at', '>=', now()->subDay())->exists()) {
            $tags[] = 'Market Price Increased';
        }
        $prevCost = $p->costs()->where('is_current', false)->orderByDesc('quoted_at')->orderByDesc('id')->first();
        if ($cost && $prevCost && Money::d($cost->total())->isGreaterThan($prevCost->total()) && $cost->created_at->gte(now()->subDays(7))) {
            $tags[] = 'Supplier Cost Increased';
        }

        $input = new PricingInput(
            $current, $costTotal, $age, (int) $s->get('pricing.cost_max_age_days', 7),
            Money::d($s->get('pricing.fee_rate')), Money::d($s->get('pricing.fee_fixed')), Money::d($s->get('pricing.delivery_cost')),
            $vat, Money::d($s->get('pricing.target_margin')), Money::d($s->get('pricing.min_profit')),
            $p->strategy ?: $s->string('pricing.strategy'),
            Money::d($s->get('pricing.undercut_amount')), Money::d($s->get('pricing.premium_percent')), Money::d($s->get('pricing.fixed_profit_amount')),
            Money::d($s->get('pricing.rounding_step') ?: '0'), $floor, $ceil, Money::d($s->get('pricing.tolerance_amount')),
            (int) $s->get('pricing.min_competitors', 2),
            $market, $excluded, $links->isNotEmpty(), $review, Money::dOrNull($p->manual_price), $tags,
        );

        return ['input' => $input, 'links' => $rows, 'cost' => $cost];
    }

    public function recalculate(Product $p): ?Recommendation
    {
        if (! $p->is_tracked) {
            return null;
        }
        ['input' => $in, 'links' => $rows, 'cost' => $cost] = $this->build($p);
        $r = $this->engine->calculate($in);
        $costAge = $in->costAgeDays;

        $snapshot = [
            'strategy' => $in->strategy, 'current' => (string) $in->currentPrice, 'cost' => (string) $in->costTotal,
            'cost_outdated' => $in->costAgeDays !== null && $in->costAgeDays > $in->costMaxAgeDays,
            'market' => array_map('strval', $in->marketPrices), 'review' => $in->hasLinksNeedingReview,
            'fee' => (string) $in->feeRate, 'feeFixed' => (string) $in->feeFixed, 'delivery' => (string) $in->deliveryCost, 'vat' => (string) $in->vatRate,
            'margin' => (string) $in->targetMargin, 'minProfit' => (string) $in->minProfit, 'undercut' => (string) $in->undercut,
            'premium' => (string) $in->premiumPercent, 'fixed' => (string) $in->fixedProfit, 'step' => (string) $in->roundingStep,
            'floor' => (string) $in->floor, 'ceil' => (string) $in->ceiling, 'tol' => (string) $in->tolerance, 'minComp' => $in->minCompetitors,
            'manual' => (string) $in->manualPrice, 'excluded' => $in->excludedCount, 'tags' => $in->tags,
        ];
        $hash = sha1(json_encode($snapshot));

        $latest = Recommendation::where('product_id', $p->id)->whereNull('superseded_at')->latest('id')->first();
        if ($latest && $latest->input_hash === $hash) {
            return $latest;
        }
        if ($latest) {
            $latest->update(['superseded_at' => now()]);
        }

        $rec = Recommendation::create([
            'product_id' => $p->id, 'calculated_at' => now(), 'input_hash' => $hash,
            'current_price' => $in->currentPrice, 'cost_total' => $in->costTotal, 'cost_age_days' => $costAge,
            'minimum_price' => $r->minimumPrice, 'market_lowest' => $r->lowest, 'market_median' => $r->median,
            'market_average' => $r->average, 'market_highest' => $r->highest,
            'eligible_count' => $r->eligibleCount, 'excluded_count' => $in->excludedCount,
            'strategy' => $in->strategy, 'recommended_price' => $r->recommendedPrice,
            'expected_profit' => $r->expectedProfit, 'expected_margin' => $r->expectedMargin, 'expected_fee' => $r->expectedFee,
            'status' => $r->status, 'tags' => $r->tags, 'warnings' => $r->warnings, 'explanation' => $r->explanation,
            'inputs' => $snapshot + ['links' => $rows, 'actionable' => $r->actionable, 'market_below_floor' => $r->marketBelowFloor],
        ]);

        $this->syncAlerts($p, $r->status);

        return $rec;
    }

    private function syncAlerts(Product $p, string $status): void
    {
        $risk = "profit-risk:{$p->id}";
        $cost = "cost-outdated:{$p->id}";
        $refs = ['product_id' => $p->id];
        if ($status === 'Profit at Risk') {
            $this->alerts->raise('profit_at_risk', 'high', "Profit at risk: {$p->name}", 'The current selling price is below the minimum profitable price.', $risk, $refs);
        } else {
            $this->alerts->resolve($risk);
        }
        if ($status === 'Supplier Cost Outdated') {
            $this->alerts->raise('cost_outdated', 'medium', "Supplier cost needs updating: {$p->name}", 'No recommendation can be made until the cost is updated.', $cost, $refs);
        } else {
            $this->alerts->resolve($cost);
        }
    }

    /** Why a link is not used in the market price, or null when it is used. */
    public function excludeReason(CompetitorLink $l, bool $acceptHigh, int $freshHours): ?string
    {
        if (! $l->is_enabled) {
            return 'Link switched off';
        }
        if (! $l->competitor->is_enabled || ! $l->competitor->include_in_pricing) {
            return 'Competitor not used for pricing';
        }
        $ok = $l->match_status === 'verified' || ($acceptHigh && $l->match_status === 'high_confidence');
        if (! $ok) {
            return $l->match_status === 'mismatched' ? 'Not the same product' : 'Match not verified';
        }
        if ($l->last_effective_price === null || $l->last_success_at === null) {
            return 'No price yet';
        }
        if ($l->last_is_suspect) {
            return 'Latest price looks wrong, waiting for confirmation';
        }
        if ($l->last_success_at->lt(now()->subHours($freshHours))) {
            return 'Price is older than '.$freshHours.' hours';
        }
        if (in_array($l->last_availability, ['out_of_stock', 'preorder'], true)) {
            return $l->last_availability === 'out_of_stock' ? 'Out of stock' : 'Pre-order only';
        }

        return null;
    }
}
