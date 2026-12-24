<?php

declare(strict_types=1);

namespace App\Infrastructure\CircuitBreaker;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Stops calling a service that keeps failing, and tests now and then whether it is back.
 * The rules are in CircuitState. This class adds the clock and the shared storage.
 */
final readonly class CircuitBreaker
{
    public function __construct(
        private string $name,
        private CircuitSettings $settings,
        private CircuitStorage $storage,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @template T
     *
     * @param \Closure(): T              $operation
     * @param \Closure(\Throwable): bool $isFailure which errors mean that the service is unhealthy
     *
     * @return T
     *
     * @throws CircuitOpen if the call was not made
     * @throws \Throwable  whatever the operation throws
     */
    public function call(\Closure $operation, \Closure $isFailure): mixed
    {
        $startedIn = $this->change(function (CircuitState $state): CircuitState {
            $now = $this->now();

            return $state->isCallAllowed($now)
                ? $state->onCallStarted($now, $this->settings)
                : throw new CircuitOpen($this->name, $state->until - $now);
        });

        try {
            $result = $operation();
        } catch (\Throwable $e) {
            $this->change(fn (CircuitState $state): CircuitState => $isFailure($e)
                ? $state->onFailure($startedIn, $this->now(), $this->settings)
                : $state->onSuccess($startedIn));

            throw $e;
        }

        $this->change(static fn (CircuitState $state): CircuitState => $state->onSuccess($startedIn));

        return $result;
    }

    /**
     * Reads the state, computes the next one, and saves it if nobody was faster. Otherwise it
     * starts again from the new state. This is optimistic locking, without holding any lock.
     *
     * @param \Closure(CircuitState): CircuitState $transition
     */
    private function change(\Closure $transition): CircuitState
    {
        try {
            do {
                $current = $this->storage->load($this->name);
                $next = $transition($current);
            } while (!$next->equals($current) && !$this->storage->replace($this->name, $current, $next));
        } catch (CircuitStorageFailed $e) {
            // Without the breaker, sales go on unprotected. With an error here, they would stop.
            $this->logger->error('Circuit breaker storage failed, letting the call through.', ['exception' => $e]);

            return CircuitState::closed();
        }

        if ($next->status !== $current->status) {
            $this->logger->warning('Circuit {circuit} went from {from} to {to}.', [
                'circuit' => $this->name,
                'from' => $current->status->value,
                'to' => $next->status->value,
            ]);
        }

        return $next;
    }

    private function now(): int
    {
        return (int) $this->clock->now()->format('Uv');
    }
}
