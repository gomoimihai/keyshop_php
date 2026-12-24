<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

use App\Application\Exception\CardDeclined;
use App\Application\Exception\PaymentRejected;
use App\Application\Exception\PaymentUnavailable;
use App\Domain\Exception\OutOfStock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Temporal\Activity;
use Temporal\Activity\ActivityInfo;
use Temporal\Common\RetryOptions;
use Temporal\Exception\Failure\ApplicationFailure;
use Temporal\Interceptor\ActivityInbound\ActivityInput;
use Temporal\Interceptor\ActivityInboundInterceptor;
use Temporal\Interceptor\Trait\ActivityInboundInterceptorTrait;

/**
 * Runs around every activity, like an interceptor in Nest, and reports what happens to it.
 *
 * Activities and not the workflow, because Temporal runs workflow code again to rebuild its
 * state. Events sent from there would be sent again each time.
 */
final readonly class ReportActivities implements ActivityInboundInterceptor
{
    use ActivityInboundInterceptorTrait;

    private const array COMPENSATIONS = ['refund', 'releaseKey', 'cancelOrder'];

    public function __construct(private ProcessEvents $events)
    {
    }

    public function handleActivityInbound(ActivityInput $input, callable $next): mixed
    {
        $info = Activity::getInfo();
        $step = substr((string) strrchr($info->type->name, '.'), 1);
        $isCompensation = \in_array($step, self::COMPENSATIONS, true);

        if ('createOrder' === $step) {
            $this->report(ProcessEventType::WorkflowStarted, $info);
        }
        $this->report($isCompensation ? ProcessEventType::CompensationStarted : ProcessEventType::StepStarted, $info, $step);

        $startedAt = hrtime(true);
        try {
            $result = $next($input);
        } catch (\Throwable $e) {
            $this->reportFailure($info, $step, $e, $this->since($startedAt));

            throw $e;
        }

        $this->report(
            $isCompensation ? ProcessEventType::CompensationSucceeded : ProcessEventType::StepSucceeded,
            $info,
            $step,
            durationMs: $this->since($startedAt),
        );

        // After these two, the workflow has nothing left to do but return.
        match ($step) {
            'completeOrder' => $this->report(ProcessEventType::WorkflowCompleted, $info),
            'cancelOrder' => $this->report(ProcessEventType::WorkflowFailed, $info),
            default => null,
        };

        return $result;
    }

    private function reportFailure(ActivityInfo $info, string $step, \Throwable $e, int $durationMs): void
    {
        $retry = $info->retryOptions ?? new RetryOptions();
        $isFinal = $info->attempt === $retry->maximumAttempts || \in_array($e::class, $retry->nonRetryableExceptions, true);

        $this->report(
            $isFinal ? ProcessEventType::StepFailed : ProcessEventType::StepRetrying,
            $info,
            $step,
            $this->reason($e),
            $durationMs,
            $isFinal ? null : $this->nextAttempt($retry, $info->attempt, $e),
        );
    }

    private function report(
        ProcessEventType $type,
        ActivityInfo $info,
        ?string $step = null,
        ?string $status = null,
        ?int $durationMs = null,
        ?\DateTimeImmutable $nextAttemptAt = null,
    ): void {
        $orderId = $info->workflowExecution?->getID();
        if (null === $orderId) {
            return;
        }

        $this->events->report(ProcessEvent::ofPurchase(
            $type,
            $orderId,
            $step,
            null === $step ? null : $info->attempt,
            null === $step ? null : (($info->retryOptions->maximumAttempts ?? 0) ?: null),
            $status,
            $durationMs,
            $nextAttemptAt,
        ));
    }

    /**
     * A fixed list and never the message of the exception, which may contain anything.
     */
    private function reason(\Throwable $e): string
    {
        return match (true) {
            $e instanceof CardDeclined => 'card_declined',
            $e instanceof OutOfStock => 'out_of_stock',
            $e instanceof PaymentRejected => 'payment_rejected',
            $e instanceof PaymentUnavailable => 'provider_unavailable',
            $e instanceof ApplicationFailure && PaymentUnavailable::class === $e->getType() => 'circuit_open',
            default => 'error',
        };
    }

    /**
     * Temporal decides this on its server and does not tell us, so we apply the same formula.
     */
    private function nextAttempt(RetryOptions $retry, int $attempt, \Throwable $e): \DateTimeImmutable
    {
        $delay = $e instanceof ApplicationFailure ? $e->getNextRetryDelay() : null;
        if (null !== $delay) {
            return CarbonImmutable::now()->add($delay);
        }

        $first = CarbonInterval::instance($retry->initialInterval ?? CarbonInterval::second())->totalMilliseconds;
        $max = CarbonInterval::instance($retry->maximumInterval ?? CarbonInterval::seconds(100))->totalMilliseconds;

        return CarbonImmutable::now()->addMilliseconds((int) min($max, $first * $retry->backoffCoefficient ** ($attempt - 1)));
    }

    private function since(int|float $startedAt): int
    {
        return (int) ((hrtime(true) - $startedAt) / 1_000_000);
    }
}
