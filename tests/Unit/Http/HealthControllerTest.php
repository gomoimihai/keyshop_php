<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\HealthController;
use App\Infrastructure\Health\HealthCheck;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class HealthControllerTest extends TestCase
{
    public function testReportsUpWhenEveryCheckPasses(): void
    {
        $response = new HealthController([$this->check('a'), $this->check('b')], new NullLogger())();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringMatchesFormat(
            '{"status":"up","checks":{"a":{"status":"up","durationMs":%d},"b":{"status":"up","durationMs":%d}}}',
            (string) $response->getContent(),
        );
    }

    public function testOneFailureMeansDownButTheOtherChecksStillRun(): void
    {
        $failing = $this->check('a', new \RuntimeException('secret-host refused the connection'));

        $response = new HealthController([$failing, $this->check('b')], new NullLogger())();

        self::assertSame(503, $response->getStatusCode());
        // Only the durations may vary, so this also proves that the failure reason is not exposed.
        self::assertStringMatchesFormat(
            '{"status":"down","checks":{"a":{"status":"down","durationMs":%d},"b":{"status":"up","durationMs":%d}}}',
            (string) $response->getContent(),
        );
    }

    private function check(string $name, ?\Throwable $failure = null): HealthCheck
    {
        return new readonly class($name, $failure) implements HealthCheck {
            public function __construct(private string $name, private ?\Throwable $failure)
            {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function check(): void
            {
                if (null !== $this->failure) {
                    throw $this->failure;
                }
            }
        };
    }
}
