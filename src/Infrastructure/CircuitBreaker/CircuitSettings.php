<?php

declare(strict_types=1);

namespace App\Infrastructure\CircuitBreaker;

final readonly class CircuitSettings
{
    /**
     * @param int $probeTimeoutMs how long a probe may stay silent before another one is allowed.
     *                            Must be longer than the protected call can take
     */
    public function __construct(
        public int $failureThreshold = 3,
        public int $openForMs = 10_000,
        public int $probeTimeoutMs = 5_000,
    ) {
    }
}
