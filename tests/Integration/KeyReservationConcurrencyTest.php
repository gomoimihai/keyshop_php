<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Command\ReserveKey;
use App\Domain\Exception\OutOfStock;
use App\Tests\Integration\Support\RunsCommandsInParallel;

final class KeyReservationConcurrencyTest extends DatabaseTestCase
{
    use RunsCommandsInParallel;

    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    public function testTenBuyersCompetingForThreeKeysNeverShareOne(): void
    {
        $game = $this->givenGameWithKeys(3);
        $commands = [];
        for ($i = 0; $i < 10; ++$i) {
            $commands[] = new ReserveKey($this->givenPendingOrder($game)->id);
        }

        $results = $this->runInParallel($this->connection(), $commands);

        self::assertCount(7, array_keys($results, OutOfStock::class, true));
        $winners = array_map(
            static fn (int $i): string => $commands[$i]->orderId,
            array_keys($results, 'done', true),
        );
        self::assertCount(3, $winners);

        // The answers must match the database: every winner owns a key, and no key is left.
        self::assertEqualsCanonicalizing($winners, $this->connection()->fetchFirstColumn(
            'SELECT order_id FROM license_keys',
        ));
        self::assertEqualsCanonicalizing($winners, $this->connection()->fetchFirstColumn(
            "SELECT id FROM orders WHERE status = 'reserved'",
        ));
    }

    public function testOverlappingRetriesOfOneOrderTakeOneKey(): void
    {
        $order = $this->givenPendingOrder($this->givenGameWithKeys(5));
        $command = new ReserveKey($order->id);

        // Temporal can start a retry while the timed-out first attempt is still running.
        $results = $this->runInParallel($this->connection(), [$command, $command, $command]);

        self::assertSame(['done', 'done', 'done'], $results);
        self::assertSame(1, $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM license_keys WHERE order_id IS NOT NULL',
        ));
    }
}
