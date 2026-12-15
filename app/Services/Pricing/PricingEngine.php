<?php

namespace App\Services\Pricing;

use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Pure calculation. Takes plain inputs and returns an explained result.
 * All money arithmetic is decimal-safe (brick/math). See docs/pricing-engine.md.
 */
class PricingEngine
{
    public const MARKET_STRATEGIES = ['match_lowest', 'below_median', 'match_median', 'premium'];

    public const STRATEGIES = [
        'match_lowest' => 'Match lowest competitor',
        'below_median' => 'Slightly below market median',
        'match_median' => 'Match market median',
        'premium' => 'Premium over market median',
        'fixed_margin' => 'Fixed profit margin',
        'fixed_profit' => 'Fixed profit amount',
        'manual' => 'Manual price',
    ];

    public const MIN_DENOMINATOR = '0.05';

    /** Minimum profitable price. Throws when the settings make no sense. */
    public function minimumPrice(PricingInput $in): BigDecimal
    {
        $this->validate($in);
        $c = $in->costTotal->plus($in->deliveryCost);
        $one = BigDecimal::one();
        $den1 = $one->dividedBy($one->plus($in->vatRate), 10, RoundingMode::HalfUp)->minus($in->feeRate);
        $this->assertDenominator($den1, 'fee and VAT');
        $p1 = $c->plus($in->minProfit)->plus($in->feeFixed)->dividedBy($den1, 8, RoundingMode::HalfUp);
        $p = $p1;
        if ($in->targetMargin->isGreaterThan(0)) {
            $den2 = $one->minus($in->targetMargin)->dividedBy($one->plus($in->vatRate), 10, RoundingMode::HalfUp)->minus($in->feeRate);
            $this->assertDenominator($den2, 'margin and fee');
            $p2 = $c->plus($in->feeFixed)->dividedBy($den2, 8, RoundingMode::HalfUp);
            $p = $p2->isGreaterThan($p1) ? $p2 : $p1;
        }

        return Money::ceil2($p);
    }

    public function profitAt(PricingInput $in, BigDecimal $price): array
    {
        $c = $in->costTotal->plus($in->deliveryCost);
        $one = BigDecimal::one();
        $fee = $price->multipliedBy($in->feeRate)->plus($in->feeFixed);
        $net = $price->dividedBy($one->plus($in->vatRate), 8, RoundingMode::HalfUp);
        $profit = $net->minus($c)->minus($fee);
        $margin = $net->isZero() ? BigDecimal::zero() : $profit->dividedBy($net, 8, RoundingMode::HalfUp);

        return [Money::r2($profit), $margin->toScale(4, RoundingMode::HalfUp), Money::r2($fee)];
    }

    public function calculate(PricingInput $in): PricingResult
    {
        $market = $this->stats($in->marketPrices);
        $isMarketStrategy = in_array($in->strategy, self::MARKET_STRATEGIES, true);
        $warnings = [];
        $base = fn (string $status, string $text, ?BigDecimal $min = null, ?BigDecimal $rec = null, bool $below = false, bool $act = false) => new PricingResult(
            $status, $min, $rec,
            $rec && $in->costTotal ? $this->profitAt($in, $rec)[0] : null,
            $rec && $in->costTotal ? $this->profitAt($in, $rec)[1] : null,
            $rec && $in->costTotal ? $this->profitAt($in, $rec)[2] : null,
            $market['lowest'], $market['median'], $market['average'], $market['highest'],
            count($in->marketPrices), $below, $act, $text, $warnings, $in->tags,
        );

        // 1. Match review: market strategy, nothing verified, something waiting for review.
        if ($isMarketStrategy && $in->hasLinksNeedingReview && count($in->marketPrices) === 0) {
            return $base('Product Match Requires Review', 'Competitor links exist for this product but none is verified yet. Confirm or reject the matches on the product page before prices can be used.');
        }

        // 2. Cost missing or outdated.
        if ($in->costTotal === null) {
            return $base('Supplier Cost Outdated', 'No supplier cost has been entered, so a safe selling price cannot be calculated. Add the latest supplier cost.');
        }
        if ($in->costAgeDays !== null && $in->costAgeDays > $in->costMaxAgeDays) {
            return $base('Supplier Cost Outdated', "The supplier cost was last updated {$in->costAgeDays} days ago, which is past the {$in->costMaxAgeDays} day limit. Update the cost before relying on a price.");
        }

        try {
            $min = $this->minimumPrice($in);
        } catch (InvalidArgumentException $e) {
            return $base('Settings Need Attention', 'The pricing settings cannot produce a price: '.$e->getMessage());
        }

        $cur = $in->currentPrice;
        $curText = $cur ? 'AED '.Money::fmt($cur) : 'no current price';
        $minText = 'AED '.Money::fmt($min);

        // 3. Selling below the minimum profitable price.
        $profitAtRisk = $cur !== null && $cur->isLessThan($min);

        // Market based strategies need enough verified, fresh, available competitors.
        $enough = count($in->marketPrices) >= max(1, $in->minCompetitors);
        if ($isMarketStrategy && ! $enough) {
            $hold = $cur !== null && $cur->isGreaterThanOrEqualTo($min) ? Money::r2($cur) : $this->roundUp($min, $in->roundingStep);
            $n = count($in->marketPrices);
            $text = "Only {$n} usable competitor price".($n === 1 ? '' : 's')." found, and at least {$in->minCompetitors} are needed. The minimum profitable price is {$minText}.";
            if ($profitAtRisk) {
                $text .= " Your current price ({$curText}) is below it, so raise it to at least AED ".Money::fmt($hold).'.';

                return $base('Profit at Risk', $text, $min, $hold, false, true);
            }

            return $base('Insufficient Market Data', $text.' No change recommended.', $min, $hold, false, false);
        }

        // Target price from the strategy.
        $raw = $this->target($in, $market, $min);
        $belowFloor = $raw->isLessThan($min);
        $target = $belowFloor ? $min : $raw;

        // Optional configured floor and ceiling.
        if ($in->floor !== null && $target->isLessThan($in->floor)) {
            $target = $in->floor;
        }
        if ($in->ceiling !== null) {
            if ($in->ceiling->isLessThan($min)) {
                $warnings[] = 'The price ceiling is below the minimum profitable price, so the ceiling was ignored.';
            } elseif ($target->isGreaterThan($in->ceiling)) {
                $target = $in->ceiling;
            }
        }
        $target = $this->roundPrice($target, $in->roundingStep, $min, $in->ceiling);

        // Hold rule: if the market is below what is profitable, never cut toward a loss.
        if ($belowFloor && $isMarketStrategy) {
            $target = ($cur !== null && $cur->isGreaterThanOrEqualTo($min)) ? Money::r2($cur) : $this->roundUp($min, $in->roundingStep);
        }

        $mkt = $market['median'] ? 'AED '.Money::fmt($market['median']) : null;
        $basis = $this->basisText($in, $market);
        $recText = 'AED '.Money::fmt($target);

        if ($belowFloor && $isMarketStrategy) {
            $text = "Do not reduce the price. Current market prices are below your profitable selling threshold. Market median is {$mkt}, minimum profitable price is {$minText}.";
            if ($profitAtRisk) {
                $text = "Your price ({$curText}) is below the minimum profitable price of {$minText}, and the market is lower still. Raise it to at least {$recText} or accept a lower margin by overriding.";

                return $base('Profit at Risk', $text, $min, $target, true, true);
            }

            return $base('Market Below Minimum', $text, $min, $target, true, false);
        }

        if ($profitAtRisk) {
            $text = "Your price ({$curText}) is below the minimum profitable price of {$minText}. Raise it to {$recText}. {$basis}";

            return $base('Profit at Risk', trim($text), $min, $target, false, true);
        }

        if ($cur === null) {
            return $base('Price Competitive', "No current price is recorded. Suggested price is {$recText}. {$basis}", $min, $target, false, false);
        }

        $diff = $cur->minus($target);
        $same = $diff->abs()->isLessThanOrEqualTo($in->tolerance);
        if ($same) {
            return $base('Price Competitive', "Current price {$curText} is within AED ".Money::fmt($in->tolerance)." of the suggested {$recText}. {$basis} Minimum profitable price is {$minText}.", $min, $target, false, false);
        }
        if ($diff->isPositive()) {
            return $base('Price Too High', "Reduce selling price to {$recText} (now {$curText}) while keeping the configured profit threshold. Minimum profitable price is {$minText}. {$basis}", $min, $target, false, true);
        }

        return $base('Price Too Low', "Raise selling price to {$recText} (now {$curText}). The market allows it and the minimum profitable price is {$minText}. {$basis}", $min, $target, false, true);
    }

    /** @param BigDecimal[] $prices */
    public function stats(array $prices): array
    {
        if (! $prices) {
            return ['lowest' => null, 'median' => null, 'average' => null, 'highest' => null];
        }
        usort($prices, fn ($a, $b) => $a->compareTo($b));
        $n = count($prices);
        $sum = array_reduce($prices, fn ($c, $p) => $c->plus($p), BigDecimal::zero());
        $mid = intdiv($n, 2);
        $median = $n % 2 ? $prices[$mid] : $prices[$mid - 1]->plus($prices[$mid])->dividedBy(2, 2, RoundingMode::HalfUp);

        return [
            'lowest' => $prices[0], 'highest' => $prices[$n - 1],
            'average' => $sum->dividedBy($n, 2, RoundingMode::HalfUp),
            'median' => Money::r2($median),
        ];
    }

    private function target(PricingInput $in, array $m, BigDecimal $min): BigDecimal
    {
        $one = BigDecimal::one();
        switch ($in->strategy) {
            case 'match_lowest':
                return $m['lowest'];
            case 'match_median':
                return $m['median'];
            case 'below_median':
                return $m['median']->minus($in->undercut);
            case 'premium':
                return $m['median']->multipliedBy($one->plus($in->premiumPercent->dividedBy(100, 8, RoundingMode::HalfUp)));
            case 'fixed_profit':
                $c = $in->costTotal->plus($in->deliveryCost);
                $den = $one->dividedBy($one->plus($in->vatRate), 10, RoundingMode::HalfUp)->minus($in->feeRate);

                return Money::ceil2($c->plus($in->fixedProfit)->plus($in->feeFixed)->dividedBy($den, 8, RoundingMode::HalfUp));
            case 'manual':
                return $in->manualPrice ?? ($in->currentPrice ?? $min);
            case 'fixed_margin':
            default:
                return $min; // minimum price already honours the target margin
        }
    }

    private function basisText(PricingInput $in, array $m): string
    {
        $n = count($in->marketPrices);
        if ($n === 0 || ! in_array($in->strategy, self::MARKET_STRATEGIES, true)) {
            return 'Based on your costs and margin rules.';
        }
        $ex = $in->excludedCount ? " {$in->excludedCount} competitor price".($in->excludedCount === 1 ? ' was' : 's were').' left out (unverified, unavailable or old).' : '';

        return "Based on {$n} verified competitor price".($n === 1 ? '' : 's').' (lowest AED '.Money::fmt($m['lowest']).', median AED '.Money::fmt($m['median']).').'.$ex;
    }

    private function roundPrice(BigDecimal $p, BigDecimal $step, BigDecimal $min, ?BigDecimal $ceiling): BigDecimal
    {
        if ($step->isLessThanOrEqualTo(0)) {
            return Money::r2($p);
        }
        $r = $p->dividedBy($step, 0, RoundingMode::HalfUp)->multipliedBy($step);
        if ($r->isLessThan($min)) {
            $r = $this->roundUp($min, $step);
        }
        if ($ceiling !== null && $ceiling->isGreaterThanOrEqualTo($min) && $r->isGreaterThan($ceiling)) {
            $r = $ceiling;
        }

        return Money::r2($r);
    }

    private function roundUp(BigDecimal $p, BigDecimal $step): BigDecimal
    {
        if ($step->isLessThanOrEqualTo(0)) {
            return Money::r2($p);
        }

        return Money::r2($p->dividedBy($step, 0, RoundingMode::Up)->multipliedBy($step));
    }

    private function validate(PricingInput $in): void
    {
        foreach (['feeRate' => 'payment fee rate', 'targetMargin' => 'target margin'] as $prop => $label) {
            $v = $in->$prop;
            if ($v->isLessThan(0) || $v->isGreaterThanOrEqualTo(1)) {
                throw new InvalidArgumentException("The {$label} must be at least 0 and below 100 percent.");
            }
        }
        foreach (['costTotal' => 'supplier cost', 'feeFixed' => 'fixed fee', 'deliveryCost' => 'delivery cost', 'minProfit' => 'minimum profit', 'vatRate' => 'VAT rate'] as $prop => $label) {
            if ($in->$prop === null || $in->$prop->isLessThan(0)) {
                throw new InvalidArgumentException("The {$label} cannot be negative.");
            }
        }
        if ($in->costTotal->isZero()) {
            throw new InvalidArgumentException('The supplier cost must be above zero.');
        }
        if ($in->floor !== null && $in->ceiling !== null && $in->floor->isGreaterThan($in->ceiling)) {
            throw new InvalidArgumentException('The price floor is above the price ceiling.');
        }
    }

    private function assertDenominator(BigDecimal $den, string $what): void
    {
        if ($den->isLessThan(self::MIN_DENOMINATOR)) {
            throw new InvalidArgumentException("The {$what} settings together must stay well below 100 percent.");
        }
    }
}
