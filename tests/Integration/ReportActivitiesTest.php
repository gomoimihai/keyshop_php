<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Exception\CardDeclined;
use App\Application\Exception\PaymentUnavailable;
use App\Infrastructure\ProcessEvents\ProcessEventStore;
use App\Infrastructure\ProcessEvents\ReportActivities;
use Carbon\CarbonInterval;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Uid\Uuid;
use Temporal\Activity;
use Temporal\Activity\ActivityContextInterface;
use Temporal\Activity\ActivityInfo;
use Temporal\Activity\ActivityType;
use Temporal\Common\RetryOptions;
use Temporal\DataConverter\EncodedValues;
use Temporal\Exception\Failure\ApplicationFailure;
use Temporal\Interceptor\ActivityInbound\ActivityInput;
use Temporal\Interceptor\Header;
use Temporal\Workflow\WorkflowExecution;

/**
 * Temporal's test server does not send the retry policy to activities, so this passes one the
 * way the real server does.
 */
final class ReportActivitiesTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    protected function tearDown(): void
    {
        Activity::setCurrentContext(null);
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, int, \Throwable, string, string, float|null}>
     */
    public static function failures(): iterable
    {
        yield 'first retry after 1 s' => ['charge', 1, new PaymentUnavailable('No answer.'), 'step.retrying', 'provider_unavailable', 1.0];
        yield 'third retry after 4 s' => ['charge', 3, new PaymentUnavailable('No answer.'), 'step.retrying', 'provider_unavailable', 4.0];
        yield 'the breaker decides the wait' => [
            'charge',
            1,
            new ApplicationFailure('Open.', PaymentUnavailable::class, false, nextRetryDelay: CarbonInterval::milliseconds(7500)->cascade()),
            'step.retrying',
            'circuit_open',
            7.5,
        ];
        yield 'last attempt' => ['charge', 5, new PaymentUnavailable('No answer.'), 'step.failed', 'provider_unavailable', null];
        yield 'final answer' => ['charge', 1, new CardDeclined(), 'step.failed', 'card_declined', null];
        yield 'a secret in the message' => ['charge', 1, new \RuntimeException('CODE-123'), 'step.retrying', 'error', 1.0];
    }

    #[DataProvider('failures')]
    public function testAFailureIsReportedAsRetryingOrFinal(
        string $step,
        int $attempt,
        \Throwable $error,
        string $type,
        string $status,
        ?float $delay,
    ): void {
        $orderId = $this->givenRunningActivity($step, $attempt);

        try {
            self::getContainer()->get(ReportActivities::class)->handleActivityInbound(
                new ActivityInput(EncodedValues::empty(), Header::empty()),
                static fn () => throw $error,
            );
            self::fail('Temporal must see the error.');
        } catch (\Throwable $e) {
            self::assertSame($error, $e);
        }

        $event = self::getContainer()->get(ProcessEventStore::class)->ofOrder($orderId)[1];
        self::assertSame([$type, $step, $attempt, 5, $status], [
            $event['type'], $event['step'], $event['attempt'], $event['maxAttempts'], $event['status'],
        ]);

        if (null === $delay) {
            self::assertNull($event['nextAttemptAt']);
        } else {
            self::assertNotNull($event['nextAttemptAt']);
            self::assertEqualsWithDelta($delay, $this->seconds($event['nextAttemptAt']) - $this->seconds($event['occurredAt']), 0.05);
        }
    }

    private function givenRunningActivity(string $step, int $attempt): string
    {
        $orderId = Uuid::v4()->toString();
        $info = new ActivityInfo();
        $info->type = new ActivityType();
        $info->type->name = 'Purchase.'.$step; // @phpstan-ignore property.readOnlyByPhpDocAssignOutOfClass (the SDK fills it by reflection)
        $info->attempt = $attempt;
        $info->workflowExecution = new WorkflowExecution($orderId);
        $info->retryOptions = RetryOptions::new()
            ->withInitialInterval(CarbonInterval::second())
            ->withMaximumInterval(CarbonInterval::seconds(10))
            ->withMaximumAttempts(5)
            ->withNonRetryableExceptions([CardDeclined::class]);

        $context = self::createStub(ActivityContextInterface::class);
        $context->method('getInfo')->willReturn($info);
        Activity::setCurrentContext($context);

        return $orderId;
    }

    private function seconds(string $time): float
    {
        return (float) new \DateTimeImmutable($time)->format('U.v');
    }
}
