<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Infrastructure\CircuitBreaker\CircuitBreaker;
use App\Infrastructure\CircuitBreaker\CircuitOpen;
use App\Infrastructure\CircuitBreaker\CircuitSettings;
use App\Infrastructure\CircuitBreaker\RedisCircuitStorage;
use App\Tests\Integration\Support\RunsCommandsInParallel;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class SharedCircuitTest extends DatabaseTestCase
{
    use RunsCommandsInParallel;

    protected function setUp(): void
    {
        self::getContainer()->get(\Redis::class)->flushDB();
    }

    public function testFailuresSeenByOneWorkerStopTheOthers(): void
    {
        $this->openCircuit(new MockClock());

        $this->expectException(CircuitOpen::class);
        $this->breaker(new MockClock())->call(static fn () => self::fail('The call was made.'), static fn (): bool => true);
    }

    public function testOnlyOneOfManyWorkersMakesTheProbeCall(): void
    {
        // Opened a minute ago, so a probe is due.
        $this->openCircuit(new MockClock('-1 minute'));

        $results = $this->runScriptInParallel($this->connection(), 'call-circuit.php', array_fill(0, 8, 'test'));

        self::assertCount(1, array_keys($results, 'called', true));
        self::assertCount(7, array_keys($results, 'refused', true));
    }

    private function openCircuit(MockClock $clock): void
    {
        for ($i = 0; $i < 3; ++$i) {
            try {
                $this->breaker($clock)->call(static fn () => throw new \RuntimeException('down'), static fn (): bool => true);
            } catch (\RuntimeException) {
            }
        }
    }

    private function breaker(MockClock $clock): CircuitBreaker
    {
        $storage = new RedisCircuitStorage(self::getContainer()->get(\Redis::class));

        return new CircuitBreaker('test', new CircuitSettings(), $storage, $clock, new NullLogger());
    }
}
