<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Bus\CommandBus;
use App\Application\Command\PlaceOrder;
use App\Application\Port\PurchaseStarter;
use App\Tests\Integration\Support\RunsCommandsInParallel;

final class PlaceOrderIdempotencyTest extends DatabaseTestCase
{
    use RunsCommandsInParallel;

    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    public function testParallelRequestsWithTheSameKeyCreateOneOrder(): void
    {
        $command = new PlaceOrder('key-1', $this->givenGameWithKeys(5)->id, 'buyer@example.com');

        $orderIds = $this->runInParallel($this->connection(), array_fill(0, 5, $command));

        self::assertCount(1, array_unique($orderIds));
        self::assertSame([$orderIds[0]], $this->connection()->fetchFirstColumn('SELECT id FROM orders'));
    }

    public function testARetryStartsThePurchaseThatTheFirstRequestFailedToStart(): void
    {
        $starter = new class implements PurchaseStarter {
            /** @var list<string> */
            public array $attempts = [];

            public function start(string $orderId, string $gameId, string $buyerEmail): void
            {
                $this->attempts[] = $orderId;

                if (1 === \count($this->attempts)) {
                    throw new \RuntimeException('Crashed after the request was saved.');
                }
            }
        };
        self::getContainer()->set(PurchaseStarter::class, $starter);
        $command = new PlaceOrder('key-1', $this->givenGameWithKeys(1)->id, 'buyer@example.com');
        $commandBus = self::getContainer()->get(CommandBus::class);

        try {
            $commandBus->execute($command);
            self::fail('The first request must not look successful.');
        } catch (\RuntimeException) {
        }
        $orderId = $commandBus->execute($command);

        self::assertSame([$orderId, $orderId], $starter->attempts);
    }
}
