<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

use App\Infrastructure\CircuitBreaker\CircuitState;
use App\Infrastructure\CircuitBreaker\CircuitStorage;
use App\Infrastructure\CircuitBreaker\RedisCircuitStorage;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Wraps the storage, because only a successful "replace" changes the circuit. The breaker does
 * not know about events, and of many workers only the one that made the change reports it.
 */
#[AsDecorator(RedisCircuitStorage::class)]
final readonly class ReportCircuitChanges implements CircuitStorage
{
    public function __construct(
        #[AutowireDecorated]
        private CircuitStorage $inner,
        private ProcessEvents $events,
    ) {
    }

    public function load(string $name): CircuitState
    {
        return $this->inner->load($name);
    }

    public function replace(string $name, CircuitState $current, CircuitState $next): bool
    {
        $replaced = $this->inner->replace($name, $current, $next);

        if ($replaced && $current->status !== $next->status) {
            $this->events->report(ProcessEvent::breakerChanged($next->status->value));
        }

        return $replaced;
    }
}
