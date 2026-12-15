<?php

namespace Tests\Unit;

use App\Services\Pricing\PricingEngine;
use App\Services\Pricing\PricingInput;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\TestCase;

class PricingEngineTest extends TestCase
{
    private function input(array $o = []): PricingInput
    {
        $d = fn ($v) => $v === null ? null : BigDecimal::of((string) $v);
        $o += [
            'current' => 4499, 'cost' => 2050, 'age' => 1, 'maxAge' => 7, 'fee' => '0.02', 'feeFixed' => 0, 'delivery' => 0,
            'vat' => 0, 'margin' => 0, 'minProfit' => 200, 'strategy' => 'match_median', 'undercut' => 0, 'premium' => 0,
            'fixedProfit' => 200, 'step' => 0, 'floor' => null, 'ceiling' => null, 'tol' => 10, 'minComp' => 2,
            'market' => [4399, 4449, 4350], 'excluded' => 0, 'links' => true, 'review' => false, 'manual' => null,
        ];

        return new PricingInput(
            $d($o['current']), $d($o['cost']), $o['age'], $o['maxAge'], $d($o['fee']), $d($o['feeFixed']), $d($o['delivery']),
            $d($o['vat']), $d($o['margin']), $d($o['minProfit']), $o['strategy'], $d($o['undercut']), $d($o['premium']),
            $d($o['fixedProfit']), $d($o['step']), $d($o['floor']), $d($o['ceiling']), $d($o['tol']), $o['minComp'],
            array_map($d, $o['market']), $o['excluded'], $o['links'], $o['review'], $d($o['manual']),
        );
    }

    public function test_example_a_profit_amount_matches_the_brief(): void
    {
        $e = new PricingEngine;
        $in = $this->input();
        $this->assertSame('2295.92', (string) $e->minimumPrice($in));
        [$profit, $margin, $fee] = $e->profitAt($in, $e->minimumPrice($in));
        $this->assertSame('200.00', (string) $profit);
        $this->assertSame('45.92', (string) $fee);
        $this->assertSame('0.0871', (string) $margin);
    }

    public function test_example_b_target_margin(): void
    {
        $e = new PricingEngine;
        $in = $this->input(['minProfit' => 0, 'margin' => '0.10']);
        $this->assertSame('2329.55', (string) $e->minimumPrice($in));
        [$profit, $margin] = $e->profitAt($in, $e->minimumPrice($in));
        $this->assertSame('232.96', (string) $profit);
        $this->assertSame('0.1000', (string) $margin);
    }

    public function test_the_larger_of_profit_and_margin_rules_wins(): void
    {
        $e = new PricingEngine;
        $in = $this->input(['minProfit' => 200, 'margin' => '0.10']);
        $this->assertSame('2329.55', (string) $e->minimumPrice($in));
    }

    public function test_example_c_impossible_margin_is_rejected(): void
    {
        $r = (new PricingEngine)->calculate($this->input(['margin' => '0.98']));
        $this->assertSame('Settings Need Attention', $r->status);
        $this->assertNull($r->recommendedPrice);
    }

    public function test_negative_or_zero_cost_is_rejected(): void
    {
        $this->assertSame('Settings Need Attention', (new PricingEngine)->calculate($this->input(['cost' => 0]))->status);
    }

    public function test_vat_inclusive_prices_raise_the_minimum(): void
    {
        $e = new PricingEngine;
        $with = $e->minimumPrice($this->input(['vat' => '0.05', 'minProfit' => 100]));
        $without = $e->minimumPrice($this->input(['minProfit' => 100]));
        $this->assertTrue($with->isGreaterThan($without));
        // (2050 + 100) / (1/1.05 - 0.02) = 2150 / 0.932381 = 2305.93
        $this->assertSame('2305.93', (string) $with);
    }

    public function test_reduce_to_median_when_profitable(): void
    {
        // cost 2000 so min price is far below market
        $r = (new PricingEngine)->calculate($this->input(['cost' => 3500, 'minProfit' => 100, 'market' => [4399, 4399, 4450]]));
        $this->assertSame('Price Too High', $r->status);
        $this->assertSame('4399.00', (string) $r->recommendedPrice);
        $this->assertTrue($r->actionable);
        $this->assertStringContainsString('Reduce selling price to AED 4,399.00', $r->explanation);
    }

    public function test_never_cut_below_minimum_when_market_is_lower(): void
    {
        // Brief: market median 2100, minimum 2250 -> do not reduce.
        $r = (new PricingEngine)->calculate($this->input(['current' => 2399, 'cost' => 2000, 'delivery' => 0, 'minProfit' => 150, 'fee' => 0, 'market' => [2100, 2100, 2150]]));
        $this->assertSame('Market Below Minimum', $r->status);
        $this->assertTrue($r->marketBelowFloor);
        $this->assertSame('2399.00', (string) $r->recommendedPrice);
        $this->assertFalse($r->actionable);
        $this->assertStringContainsString('Do not reduce the price', $r->explanation);
    }

    public function test_price_below_minimum_is_profit_at_risk_and_raised(): void
    {
        $r = (new PricingEngine)->calculate($this->input(['current' => 2100, 'market' => [2100, 2100, 2150]]));
        $this->assertSame('Profit at Risk', $r->status);
        $this->assertSame('2295.92', (string) $r->recommendedPrice);
        $this->assertTrue($r->recommendedPrice->isGreaterThanOrEqualTo($r->minimumPrice));
    }

    public function test_recommendation_is_never_below_minimum_for_any_strategy(): void
    {
        foreach (array_keys(PricingEngine::STRATEGIES) as $s) {
            $r = (new PricingEngine)->calculate($this->input(['strategy' => $s, 'current' => 3000, 'market' => [1500, 1600, 1700], 'manual' => 1000]));
            if ($r->recommendedPrice) {
                $this->assertTrue($r->recommendedPrice->isGreaterThanOrEqualTo($r->minimumPrice), $s);
            }
        }
    }

    public function test_not_enough_competitors_holds_the_price(): void
    {
        $r = (new PricingEngine)->calculate($this->input(['cost' => 3500, 'market' => [4300]]));
        $this->assertSame('Insufficient Market Data', $r->status);
        $this->assertSame('4499.00', (string) $r->recommendedPrice);
        $this->assertFalse($r->actionable);
    }

    public function test_cost_based_strategies_do_not_need_the_market(): void
    {
        $r = (new PricingEngine)->calculate($this->input(['strategy' => 'fixed_profit', 'market' => [], 'current' => 2600, 'fixedProfit' => 200]));
        $this->assertSame('Price Too High', $r->status);
        $this->assertSame('2295.92', (string) $r->recommendedPrice);
    }

    public function test_missing_or_old_cost_blocks_recommendation(): void
    {
        $e = new PricingEngine;
        $this->assertSame('Supplier Cost Outdated', $e->calculate($this->input(['cost' => null]))->status);
        $r = $e->calculate($this->input(['age' => 9]));
        $this->assertSame('Supplier Cost Outdated', $r->status);
        $this->assertNull($r->recommendedPrice);
    }

    public function test_unverified_links_need_review(): void
    {
        $r = (new PricingEngine)->calculate($this->input(['market' => [], 'review' => true]));
        $this->assertSame('Product Match Requires Review', $r->status);
    }

    public function test_within_tolerance_is_competitive(): void
    {
        $r = (new PricingEngine)->calculate($this->input(['cost' => 3500, 'current' => 4405, 'market' => [4399, 4399, 4450]]));
        $this->assertSame('Price Competitive', $r->status);
    }

    public function test_price_too_low_when_market_is_higher(): void
    {
        $r = (new PricingEngine)->calculate($this->input(['cost' => 3500, 'current' => 4100, 'market' => [4399, 4399, 4450]]));
        $this->assertSame('Price Too Low', $r->status);
        $this->assertSame('4399.00', (string) $r->recommendedPrice);
    }

    public function test_median_even_and_odd(): void
    {
        $e = new PricingEngine;
        $b = fn (array $a) => array_map(fn ($x) => BigDecimal::of((string) $x), $a);
        $this->assertSame('300.00', (string) $e->stats($b([100, 300, 900]))['median']);
        $this->assertSame('250.00', (string) $e->stats($b([100, 200, 300, 900]))['median']);
        $this->assertSame('100', (string) $e->stats($b([100, 300, 900]))['lowest']);
    }

    public function test_rounding_never_crosses_the_floor(): void
    {
        $r = (new PricingEngine)->calculate($this->input(['strategy' => 'fixed_profit', 'step' => 10, 'current' => 3000]));
        $this->assertSame('2300.00', (string) $r->recommendedPrice);
    }

    public function test_undercut_and_premium(): void
    {
        $e = new PricingEngine;
        $r = $e->calculate($this->input(['cost' => 3500, 'strategy' => 'below_median', 'undercut' => 5, 'market' => [4400, 4400, 4400], 'current' => 4600]));
        $this->assertSame('4395.00', (string) $r->recommendedPrice);
        $r = $e->calculate($this->input(['cost' => 3500, 'strategy' => 'premium', 'premium' => 3, 'market' => [4000, 4000, 4000], 'current' => 4000]));
        $this->assertSame('4120.00', (string) $r->recommendedPrice);
    }
}
