<?php

namespace App\Services\Pricing;

use Brick\Math\BigDecimal;

/** Plain inputs for one calculation. The engine never reads the database. */
final class PricingInput
{
    /**
     * @param  BigDecimal[]  $marketPrices  eligible competitor prices
     * @param  array<string,string>  $tags
     */
    public function __construct(
        public ?BigDecimal $currentPrice,
        public ?BigDecimal $costTotal,
        public ?int $costAgeDays,
        public int $costMaxAgeDays,
        public BigDecimal $feeRate,
        public BigDecimal $feeFixed,
        public BigDecimal $deliveryCost,
        public BigDecimal $vatRate,
        public BigDecimal $targetMargin,
        public BigDecimal $minProfit,
        public string $strategy,
        public BigDecimal $undercut,
        public BigDecimal $premiumPercent,
        public BigDecimal $fixedProfit,
        public BigDecimal $roundingStep,
        public ?BigDecimal $floor,
        public ?BigDecimal $ceiling,
        public BigDecimal $tolerance,
        public int $minCompetitors,
        public array $marketPrices = [],
        public int $excludedCount = 0,
        public bool $hasLinks = false,
        public bool $hasLinksNeedingReview = false,
        public ?BigDecimal $manualPrice = null,
        public array $tags = [],
    ) {}
}
