<?php

declare(strict_types=1);

namespace App\Infrastructure\CircuitBreaker;

interface CircuitStorage
{
    /**
     * @throws CircuitStorageFailed
     */
    public function load(string $name): CircuitState;

    /**
     * Saves the next state only if the stored one is still the expected one.
     *
     * @return bool false if another process changed it first
     *
     * @throws CircuitStorageFailed
     */
    public function replace(string $name, CircuitState $expected, CircuitState $next): bool;
}
