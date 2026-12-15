<?php

namespace App\Services\Monitoring;

final class FetchResponse
{
    public function __construct(
        public string $outcome, // ok | blocked | blocked_by_robots | not_found | http_error | timeout
        public ?string $body = null,
        public ?int $status = null,
        public ?string $message = null,
        public int $durationMs = 0,
    ) {}

    public function ok(): bool
    {
        return $this->outcome === 'ok';
    }
}
