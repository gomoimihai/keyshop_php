<?php

declare(strict_types=1);

namespace App\Infrastructure\Temporal;

use App\Application\Bus\CommandBus;
use App\Application\Command\CancelOrder;
use App\Application\Command\CompleteOrder;
use App\Application\Command\CreateOrder;
use App\Application\Command\ReleaseKey;
use App\Application\Command\ReserveKey;
use App\Application\Exception\PaymentUnavailable;
use App\Application\Port\OrderRepository;
use App\Application\Port\PaymentGateway;
use Carbon\CarbonInterval;
use Temporal\Exception\Failure\ApplicationFailure;

final readonly class DefaultPurchaseActivities implements PurchaseActivities
{
    public function __construct(
        private CommandBus $commandBus,
        private OrderRepository $orders,
        private PaymentGateway $payments,
    ) {
    }

    public function createOrder(PurchaseInput $input): void
    {
        $this->commandBus->execute(new CreateOrder($input->orderId, $input->gameId, $input->buyerEmail));
    }

    public function cancelOrder(PurchaseInput $input): void
    {
        $this->commandBus->execute(new CancelOrder($input->orderId, $input->gameId, $input->buyerEmail));
    }

    public function reserveKey(string $orderId): void
    {
        $this->commandBus->execute(new ReserveKey($orderId));
    }

    public function releaseKey(string $orderId): void
    {
        $this->commandBus->execute(new ReleaseKey($orderId));
    }

    public function charge(string $orderId): void
    {
        // Not a command: that would keep a database transaction open during a slow HTTP call.
        $amountCents = $this->orders->get($orderId)->priceCents;
        $this->pay(fn () => $this->payments->charge($orderId, $amountCents));
    }

    public function refund(string $orderId): void
    {
        $this->pay(fn () => $this->payments->refund($orderId));
    }

    public function completeOrder(string $orderId): void
    {
        $this->commandBus->execute(new CompleteOrder($orderId));
    }

    /**
     * Where the circuit breaker and Temporal's retries meet: while the circuit is open, trying
     * again is pointless, so Temporal is told to wait until the next probe is allowed.
     *
     * @param \Closure(): mixed $call
     */
    private function pay(\Closure $call): void
    {
        try {
            $call();
        } catch (PaymentUnavailable $e) {
            if (null === $e->retryAfterMs) {
                throw $e;
            }

            // Without cascade(), the SDK (2.22) counts everything above a second twice.
            $delay = CarbonInterval::milliseconds($e->retryAfterMs)->cascade();

            throw new ApplicationFailure($e->getMessage(), PaymentUnavailable::class, nonRetryable: false, nextRetryDelay: $delay);
        }
    }
}
