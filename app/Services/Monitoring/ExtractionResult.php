<?php

namespace App\Services\Monitoring;

use Brick\Math\BigDecimal;

final class ExtractionResult
{
    public function __construct(
        public string $status, // ok | parse_failed | not_found | blocked | blocked_by_robots | timeout | http_error | validation_failed
        public ?string $message = null,
        public ?string $title = null,
        public ?string $sku = null,
        public ?string $gtin = null,
        public ?BigDecimal $regular = null,
        public ?BigDecimal $sale = null,
        public ?BigDecimal $effective = null,
        public string $currency = 'AED',
        public string $availability = 'unknown',
        public ?int $httpStatus = null,
        public ?int $durationMs = null,
    ) {}

    public function ok(): bool
    {
        return $this->status === 'ok';
    }

    public static function failed(string $status, string $message, ?int $http = null, ?int $ms = null): self
    {
        return new self($status, $message, httpStatus: $http, durationMs: $ms);
    }
}
