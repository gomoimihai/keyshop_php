<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

final readonly class HealthCheckResult
{
    public function __construct(
        public HealthStatus $status,
        public int $durationMs,
    ) {
    }
}
