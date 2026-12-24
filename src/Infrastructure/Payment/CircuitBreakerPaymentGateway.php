<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment;

use App\Application\Exception\PaymentUnavailable;
use App\Application\Port\PaymentGateway;
use App\Infrastructure\CircuitBreaker\CircuitBreaker;
use App\Infrastructure\CircuitBreaker\CircuitOpen;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Wraps the real client. Callers ask for a PaymentGateway and do not know this exists.
 */
#[AsDecorator(HttpPaymentGateway::class)]
final readonly class CircuitBreakerPaymentGateway implements PaymentGateway
{
    public function __construct(
        #[AutowireDecorated]
        private PaymentGateway $inner,
        private CircuitBreaker $circuitBreaker,
    ) {
    }

    public function charge(string $orderId, int $amountCents): bool
    {
        return $this->protect(fn () => $this->inner->charge($orderId, $amountCents));
    }

    public function refund(string $orderId): void
    {
        $this->protect(function () use ($orderId): void { $this->inner->refund($orderId); });
    }

    /**
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    private function protect(\Closure $call): mixed
    {
        try {
            // Only "unavailable" counts against the provider. A declined card is a correct answer.
            return $this->circuitBreaker->call($call, static fn (\Throwable $e): bool => $e instanceof PaymentUnavailable);
        } catch (CircuitOpen $e) {
            throw new PaymentUnavailable('Not called: the payment provider is failing.', $e->retryAfterMs, $e);
        }
    }
}
