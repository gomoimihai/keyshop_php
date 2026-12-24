<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Bus\CommandBus;
use App\Application\Exception\PaymentUnavailable;
use App\Application\Port\OrderRepository;
use App\Application\Port\PaymentGateway;
use App\Domain\Exception\InvalidOrderTransition;
use App\Infrastructure\Temporal\DefaultPurchaseActivities;
use App\Infrastructure\Temporal\PurchaseInput;
use Symfony\Component\Uid\Uuid;
use Temporal\Exception\Failure\ApplicationFailure;

/**
 * What Temporal may do to a step: run it twice, or run it after its own compensation.
 */
final class PurchaseActivitiesTest extends DatabaseTestCase
{
    private DefaultPurchaseActivities $activities;
    private PurchaseInput $purchase;

    protected function setUp(): void
    {
        $this->resetDatabase();
        $this->activities = self::getContainer()->get(DefaultPurchaseActivities::class);
        $this->purchase = new PurchaseInput(Uuid::v4()->toString(), $this->givenGameWithKeys(2)->id, 'buyer@example.com');
    }

    public function testRunningEveryStepTwiceSellsOneKey(): void
    {
        $this->twice(fn () => $this->activities->createOrder($this->purchase));
        $this->twice(fn () => $this->activities->reserveKey($this->purchase->orderId));
        $this->twice(fn () => $this->activities->completeOrder($this->purchase->orderId));

        self::assertSame('completed', $this->orderStatus());
        self::assertSame(1, $this->keysInStock());
    }

    public function testRunningEveryCompensationTwiceUndoesThePurchaseOnce(): void
    {
        $this->activities->createOrder($this->purchase);
        $this->activities->reserveKey($this->purchase->orderId);

        $this->twice(fn () => $this->activities->releaseKey($this->purchase->orderId));
        $this->twice(fn () => $this->activities->cancelOrder($this->purchase));

        self::assertSame('cancelled', $this->orderStatus());
        self::assertSame(2, $this->keysInStock());
    }

    public function testAReservationThatArrivesAfterItsReleaseTakesNoKey(): void
    {
        $this->activities->createOrder($this->purchase);
        $this->activities->releaseKey($this->purchase->orderId);

        try {
            $this->activities->reserveKey($this->purchase->orderId);
            self::fail('The reservation must be refused.');
        } catch (InvalidOrderTransition) {
        }

        self::assertSame(2, $this->keysInStock());
    }

    public function testAnOrderThatArrivesAfterItsCancellationStaysCancelled(): void
    {
        $this->activities->cancelOrder($this->purchase);
        $this->activities->createOrder($this->purchase);

        self::assertSame('cancelled', $this->orderStatus());
    }

    public function testARevealedKeyIsNeverReleased(): void
    {
        $this->activities->createOrder($this->purchase);
        $this->activities->reserveKey($this->purchase->orderId);
        $this->activities->completeOrder($this->purchase->orderId);

        try {
            $this->activities->releaseKey($this->purchase->orderId);
            self::fail('The release must be refused.');
        } catch (InvalidOrderTransition) {
        }

        self::assertSame('completed', $this->orderStatus());
        self::assertSame(1, $this->keysInStock());
    }

    public function testAnOpenCircuitTellsTemporalHowLongToWait(): void
    {
        $payments = self::createStub(PaymentGateway::class);
        $payments->method('refund')->willThrowException(new PaymentUnavailable('Circuit open.', retryAfterMs: 7500));
        $activities = new DefaultPurchaseActivities(
            self::getContainer()->get(CommandBus::class),
            self::getContainer()->get(OrderRepository::class),
            $payments,
        );

        try {
            $activities->refund($this->purchase->orderId);
            self::fail('The refund must fail.');
        } catch (ApplicationFailure $failure) {
            self::assertFalse($failure->isNonRetryable());
            self::assertSame('7 s 500000 us', $failure->getNextRetryDelay()?->format('%s s %F us'));
        }
    }

    /**
     * @param \Closure(): void $step
     */
    private function twice(\Closure $step): void
    {
        $step();
        $step();
    }

    private function orderStatus(): mixed
    {
        return $this->connection()->fetchOne('SELECT status FROM orders');
    }

    private function keysInStock(): mixed
    {
        return $this->connection()->fetchOne('SELECT COUNT(*) FROM license_keys WHERE order_id IS NULL');
    }
}
