<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\CircuitBreaker;

use App\Infrastructure\CircuitBreaker\CircuitState;
use App\Infrastructure\CircuitBreaker\CircuitStorage;

final class InMemoryCircuitStorage implements CircuitStorage
{
    public CircuitState $state;

    /** @var (\Closure(): void)|null runs once, just before the next write */
    public ?\Closure $beforeNextReplace = null;

    public function __construct()
    {
        $this->state = CircuitState::closed();
    }

    public function load(string $name): CircuitState
    {
        return $this->state;
    }

    public function replace(string $name, CircuitState $expected, CircuitState $next): bool
    {
        if (null !== $interruption = $this->beforeNextReplace) {
            $this->beforeNextReplace = null;
            $interruption();
        }

        if (!$this->state->equals($expected)) {
            return false;
        }

        $this->state = $next;

        return true;
    }
}
