<?php

declare(strict_types=1);

namespace App\Infrastructure\CircuitBreaker;

/**
 * All the rules of the breaker, without I/O. Each method returns the next state, like a reducer.
 * Times are Unix milliseconds.
 */
final readonly class CircuitState
{
    /**
     * @param int $failures failures in a row, while closed
     * @param int $until    open: when a probe is allowed. Half-open: when the current probe is
     *                      given up. This also identifies the probe
     */
    private function __construct(
        public CircuitStatus $status,
        public int $failures = 0,
        public int $until = 0,
    ) {
    }

    public static function closed(): self
    {
        return new self(CircuitStatus::Closed);
    }

    public function isCallAllowed(int $now): bool
    {
        // Half-open refuses calls while a probe is running. If its worker died, the time
        // limit passes and somebody else may try.
        return CircuitStatus::Closed === $this->status || $now >= $this->until;
    }

    /**
     * The state after letting a call through. Only valid if isCallAllowed().
     */
    public function onCallStarted(int $now, CircuitSettings $settings): self
    {
        return CircuitStatus::Closed === $this->status
            ? $this
            : new self(CircuitStatus::HalfOpen, until: $now + $settings->probeTimeoutMs);
    }

    /**
     * @param self $startedIn the state returned by onCallStarted() for this call
     */
    public function onSuccess(self $startedIn): self
    {
        return $this->ignores($startedIn) ? $this : self::closed();
    }

    /**
     * @param self $startedIn the state returned by onCallStarted() for this call
     */
    public function onFailure(self $startedIn, int $now, CircuitSettings $settings): self
    {
        if ($this->ignores($startedIn)) {
            return $this;
        }

        $failures = $this->failures + 1;

        return CircuitStatus::HalfOpen === $this->status || $failures >= $settings->failureThreshold
            ? new self(CircuitStatus::Open, until: $now + $settings->openForMs)
            : new self(CircuitStatus::Closed, $failures);
    }

    public function equals(self $other): bool
    {
        return $this->status === $other->status
            && $this->failures === $other->failures
            && $this->until === $other->until;
    }

    public function toString(): string
    {
        return $this->status->value.':'.$this->failures.':'.$this->until;
    }

    public static function fromString(string $value): self
    {
        [$status, $failures, $until] = explode(':', $value) + ['', '0', '0'];

        return new self(CircuitStatus::from($status), (int) $failures, (int) $until);
    }

    /**
     * A slow call can finish after the breaker has moved on. Its result is old news: while open
     * nothing counts, and while half-open only the current probe does.
     */
    private function ignores(self $startedIn): bool
    {
        return match ($this->status) {
            CircuitStatus::Closed => CircuitStatus::Closed !== $startedIn->status,
            CircuitStatus::Open => true,
            CircuitStatus::HalfOpen => !$this->equals($startedIn),
        };
    }
}
