<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Order;
use Symfony\Component\Process\Process;

final class KeyReservationConcurrencyTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    public function testTenBuyersCompetingForThreeKeysNeverShareOne(): void
    {
        $game = $this->givenGameWithKeys(3);
        $orders = [];
        for ($i = 0; $i < 10; ++$i) {
            $orders[] = $this->givenPendingOrder($game);
        }

        $results = $this->reserveAtTheSameTime($orders);

        $winners = array_keys($results, 'reserved', true);
        self::assertCount(3, $winners);
        self::assertCount(7, array_keys($results, 'out of stock', true));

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

        // Temporal can start a retry while the timed-out first attempt is still running.
        $results = $this->reserveAtTheSameTime([$order, $order, $order]);

        self::assertSame([$order->id => 'reserved'], $results);
        self::assertSame(1, $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM license_keys WHERE order_id IS NOT NULL',
        ));
    }

    /**
     * @param list<Order> $orders one process is started per entry
     *
     * @return array<string, string> the last result by order id
     */
    private function reserveAtTheSameTime(array $orders): array
    {
        $this->connection()->executeQuery('SELECT pg_advisory_lock(1)');

        $processes = [];
        foreach ($orders as $order) {
            $process = new Process(['php', __DIR__.'/Support/reserve-key.php', $order->id], timeout: 20);
            $process->start();
            $processes[] = [$order->id, $process];
        }

        foreach ($processes as [, $process]) {
            $process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready'));
        }

        $this->connection()->executeQuery('SELECT pg_advisory_unlock(1)');

        $results = [];
        foreach ($processes as [$orderId, $process]) {
            self::assertSame(0, $process->wait(), $process->getErrorOutput());
            $results[$orderId] = trim(str_replace('ready', '', $process->getOutput()));
        }

        return $results;
    }
}
