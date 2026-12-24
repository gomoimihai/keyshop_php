<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

final readonly class RedisHealthCheck implements HealthCheck
{
    public function __construct(private \Redis $redis)
    {
    }

    public function name(): string
    {
        return 'redis';
    }

    public function check(): void
    {
        $this->redis->ping();
    }
}
