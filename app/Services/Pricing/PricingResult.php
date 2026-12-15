<?php

namespace App\Services\Pricing;

use Brick\Math\BigDecimal;

final class PricingResult
{
    public function __construct(
        public string $status,
        public ?BigDecimal $minimumPrice,
        public ?BigDecimal $recommendedPrice,
        public ?BigDecimal $expectedProfit,
        public ?BigDecimal $expectedMargin,
        public ?BigDecimal $expectedFee,
        public ?BigDecimal $lowest,
        public ?BigDecimal $median,
        public ?BigDecimal $average,
        public ?BigDecimal $highest,
        public int $eligibleCount,
        public bool $marketBelowFloor,
        public bool $actionable,
        public string $explanation,
        public array $warnings = [],
        public array $tags = [],
    ) {}
}
