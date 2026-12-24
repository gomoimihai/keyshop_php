<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\CircuitBreaker;

use App\Infrastructure\CircuitBreaker\CircuitBreaker;
use App\Infrastructure\CircuitBreaker\CircuitOpen;
use App\Infrastructure\CircuitBreaker\CircuitSettings;
use App\Infrastructure\CircuitBreaker\CircuitState;
use App\Infrastructure\CircuitBreaker\CircuitStatus;
use App\Infrastructure\CircuitBreaker\CircuitStorage;
use App\Infrastructure\CircuitBreaker\CircuitStorageFailed;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * Settings used here: opens after 3 failures, for 10 seconds. A probe may take 5 seconds.
 */
final class CircuitBreakerTest extends TestCase
{
    private InMemoryCircuitStorage $storage;
    private MockClock $clock;
    private CircuitBreaker $breaker;

    protected function setUp(): void
    {
        $this->storage = new InMemoryCircuitStorage();
        $this->clock = new MockClock();
        $this->breaker = $this->breakerWith($this->storage);
    }

    public function testClosedLetsCallsThroughAndReturnsTheirResult(): void
    {
        self::assertSame('ok', $this->succeed());
        $this->assertStatus(CircuitStatus::Closed);
    }

    public function testOpensAfterThreeFailuresInARowAndThenRefusesCalls(): void
    {
        $this->fail3Times();
        $this->assertStatus(CircuitStatus::Open);

        $this->clock->sleep(4);

        self::assertSame(6000, $this->refusedForMs());
    }

    public function testASuccessResetsTheCount(): void
    {
        $this->failOnce();
        $this->failOnce();
        $this->succeed();
        $this->failOnce();
        $this->failOnce();

        $this->assertStatus(CircuitStatus::Closed);
    }

    public function testAnErrorThatIsNotTheServicesFaultCountsAsASuccess(): void
    {
        $this->failOnce();
        $this->failOnce();

        try {
            $this->breaker->call(fn (): mixed => $this->raise(new \DomainException('declined')), $this->isFailure(...));
            self::fail('The error must reach the caller.');
        } catch (\DomainException) {
        }
        $this->failOnce();

        $this->assertStatus(CircuitStatus::Closed);
    }

    public function testAfterTheWaitASuccessfulProbeClosesTheCircuit(): void
    {
        $this->fail3Times();
        $this->clock->sleep(10);

        $this->breaker->call(function (): void {
            $this->assertStatus(CircuitStatus::HalfOpen);
        }, $this->isFailure(...));

        $this->assertStatus(CircuitStatus::Closed);
    }

    public function testAFailedProbeOpensTheCircuitAgainForTheFullTime(): void
    {
        $this->fail3Times();
        $this->clock->sleep(10);

        $this->failOnce();

        $this->assertStatus(CircuitStatus::Open);
        self::assertSame(10_000, $this->refusedForMs());
    }

    public function testOtherCallsAreRefusedWhileAProbeIsRunning(): void
    {
        $this->fail3Times();
        $this->clock->sleep(10);

        $this->breaker->call(function (): void {
            self::assertSame(5000, $this->refusedForMs());
        }, $this->isFailure(...));
    }

    public function testAnotherProbeIsAllowedWhenTheFirstOneNeverReports(): void
    {
        $this->fail3Times();
        $this->clock->sleep(10);

        $this->breaker->call(function (): void {
            $this->clock->sleep(5);
            self::assertSame('ok', $this->succeed());
        }, $this->isFailure(...));

        $this->assertStatus(CircuitStatus::Closed);
    }

    public function testALateSuccessDoesNotCloseACircuitThatOpenedMeanwhile(): void
    {
        $this->breaker->call($this->fail3Times(...), $this->isFailure(...));

        $this->assertStatus(CircuitStatus::Open);
    }

    public function testFailuresReportedAtTheSameMomentAreAllCounted(): void
    {
        $this->failOnce();
        $this->storage->beforeNextReplace = $this->failOnce(...);

        $this->failOnce();

        $this->assertStatus(CircuitStatus::Open);
    }

    public function testCallsGoThroughWhenTheStorageIsDown(): void
    {
        $broken = self::createStub(CircuitStorage::class);
        $broken->method('load')->willThrowException(new CircuitStorageFailed());

        $this->breaker = $this->breakerWith($broken);

        self::assertSame('ok', $this->succeed());
    }

    public function testStateSurvivesBeingStoredAsText(): void
    {
        $this->fail3Times();

        self::assertTrue($this->storage->state->equals(CircuitState::fromString($this->storage->state->toString())));
    }

    private function breakerWith(CircuitStorage $storage): CircuitBreaker
    {
        return new CircuitBreaker('test', new CircuitSettings(3, 10_000, 5_000), $storage, $this->clock, new NullLogger());
    }

    private function isFailure(\Throwable $e): bool
    {
        return $e instanceof \RuntimeException;
    }

    private function raise(\Exception $e): mixed
    {
        throw $e;
    }

    private function succeed(): string
    {
        return $this->breaker->call(static fn (): string => 'ok', $this->isFailure(...));
    }

    private function failOnce(): void
    {
        try {
            $this->breaker->call(fn (): mixed => $this->raise(new \RuntimeException('down')), $this->isFailure(...));
        } catch (\RuntimeException $e) {
            self::assertSame('down', $e->getMessage(), 'The call was refused.');
        }
    }

    private function fail3Times(): void
    {
        $this->failOnce();
        $this->failOnce();
        $this->failOnce();
    }

    private function refusedForMs(): int
    {
        try {
            $this->breaker->call(static fn () => self::fail('The call was made.'), $this->isFailure(...));
        } catch (CircuitOpen $e) {
            return $e->retryAfterMs;
        }
    }

    private function assertStatus(CircuitStatus $expected): void
    {
        self::assertSame($expected, $this->storage->state->status);
    }
}
