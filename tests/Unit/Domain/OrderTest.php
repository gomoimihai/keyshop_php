<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Exception\InvalidOrderTransition;
use App\Domain\Game;
use App\Domain\Order;
use App\Domain\OrderStatus;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    public function testFollowsTheHappyPath(): void
    {
        $order = $this->order();
        self::assertSame(OrderStatus::Pending, $order->status);

        $order->markReserved();
        self::assertSame(OrderStatus::Reserved, $order->status);

        $order->complete();
        self::assertSame(OrderStatus::Completed, $order->status);
    }

    #[TestWith([false], 'while pending')]
    #[TestWith([true], 'after reserving')]
    public function testCanBeCancelledBeforeItIsCompleted(bool $reserved): void
    {
        $order = $this->order();
        if ($reserved) {
            $order->markReserved();
        }

        $order->startCancelling();
        $order->cancel();

        self::assertSame(OrderStatus::Cancelled, $order->status);
    }

    public function testCannotBeCancelledOnceCompleted(): void
    {
        $order = $this->order();
        $order->markReserved();
        $order->complete();

        $this->expectException(InvalidOrderTransition::class);
        $order->startCancelling();
    }

    public function testCannotCompleteWithoutAReservedKey(): void
    {
        $this->expectException(InvalidOrderTransition::class);
        $this->order()->complete();
    }

    public function testCannotReserveOnceCancellingHasStarted(): void
    {
        $order = $this->order();
        $order->startCancelling();

        $this->expectException(InvalidOrderTransition::class);
        $order->markReserved();
    }

    private function order(): Order
    {
        return new Order('order-1', new Game('game-1', 'Neon Drift', 1999), 'buyer@example.com');
    }
}
