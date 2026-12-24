<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Bus\CommandBus;
use App\Application\Command\ReserveKey;
use App\Domain\Exception\OutOfStock;

final class OutboxTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    public function testEventsAreStoredTogetherWithTheChange(): void
    {
        $order = $this->givenPendingOrder($this->givenGameWithKeys(1));

        $this->reserve($order->id);

        self::assertSame(2, $this->countEvents());
    }

    public function testNoEventsRemainWhenTheTransactionIsRolledBack(): void
    {
        $order = $this->givenPendingOrder($this->givenGameWithKeys(1));

        try {
            $this->entityManager()->wrapInTransaction(function () use ($order): void {
                $this->reserve($order->id);
                self::assertSame(2, $this->countEvents());

                throw new \RuntimeException('Something later fails.');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(0, $this->countEvents());
    }

    public function testAFailedCommandChangesNothing(): void
    {
        $order = $this->givenPendingOrder($this->givenGameWithKeys(0));

        try {
            $this->reserve($order->id);
            self::fail('Expected the game to be out of stock.');
        } catch (OutOfStock) {
        }

        self::assertSame('pending', $this->connection()->fetchOne('SELECT status FROM orders'));
        self::assertSame(0, $this->countEvents());
    }

    private function reserve(string $orderId): void
    {
        self::getContainer()->get(CommandBus::class)->execute(new ReserveKey($orderId));
    }

    private function countEvents(): mixed
    {
        return $this->connection()->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'events'");
    }
}
