<?php

declare(strict_types=1);

namespace App\Infrastructure\Temporal;

use App\Application\Exception\CardDeclined;
use App\Application\Exception\PaymentRejected;
use App\Domain\Exception\GameNotFound;
use App\Domain\Exception\InvalidOrderTransition;
use App\Domain\Exception\OutOfStock;
use App\Domain\OrderStatus;
use Carbon\CarbonInterval;
use Temporal\Activity\ActivityOptions;
use Temporal\Common\RetryOptions;
use Temporal\Exception\Failure\TemporalFailure;
use Temporal\Internal\Workflow\ActivityProxy;
use Temporal\Workflow;
use Temporal\Workflow\ReturnType;
use Temporal\Workflow\Saga;
use Temporal\Workflow\WorkflowInterface;
use Temporal\Workflow\WorkflowMethod;

/**
 * A purchase as a saga: each step has a compensation that undoes it, and a failure runs the
 * compensations in reverse order.
 *
 * Temporal rebuilds a workflow after a crash by running this code again and comparing it with
 * the history. So it must always take the same path: no I/O, no clock, no random values.
 */
#[WorkflowInterface]
final class PurchaseWorkflow
{
    /** Final answers. Trying again cannot change them. */
    private const array NOT_RETRYABLE = [
        CardDeclined::class,
        PaymentRejected::class,
        OutOfStock::class,
        GameNotFound::class,
        InvalidOrderTransition::class,
    ];

    /** @var ActivityProxy<PurchaseActivities> */
    private ActivityProxy $database;
    /** @var ActivityProxy<PurchaseActivities> */
    private ActivityProxy $payment;
    /** @var ActivityProxy<PurchaseActivities> */
    private ActivityProxy $untilItWorks;

    public function __construct()
    {
        $this->database = $this->activities(5, $this->retries(500, 10)
            ->withMaximumAttempts(5)
            ->withNonRetryableExceptions(self::NOT_RETRYABLE));
        // Longer than the 3 seconds after which the HTTP client gives up, so that a slow
        // provider is reported by our own code and only a crash runs into this limit.
        $this->payment = $this->activities(10, $this->retries(1000, 10)
            ->withMaximumAttempts(5)
            ->withNonRetryableExceptions(self::NOT_RETRYABLE));
        // Compensations and the final step retry on every error, without a limit. Giving up would
        // keep the buyer's money. An error that never goes away stays visible in Temporal, and
        // the purchase continues once somebody has fixed the cause.
        $this->untilItWorks = $this->activities(10, $this->retries(1000, 30));
    }

    /**
     * @return \Generator<int, mixed, mixed, string>
     */
    #[WorkflowMethod('Purchase')]
    #[ReturnType('string')]
    public function run(PurchaseInput $input): \Generator
    {
        $orderId = $input->orderId;
        $saga = new Saga();

        try {
            // Each compensation is registered BEFORE its step. A step can succeed and still
            // time out, and then we would never reach a line after it.
            $saga->addCompensation(fn () => yield $this->untilItWorks->cancelOrder($input));
            yield $this->database->createOrder($input);

            $saga->addCompensation(fn () => yield $this->untilItWorks->releaseKey($orderId));
            yield $this->database->reserveKey($orderId);

            $saga->addCompensation(fn () => yield $this->untilItWorks->refund($orderId));
            yield $this->payment->charge($orderId);
        } catch (TemporalFailure) {
            yield $saga->compensate();

            // A normal result and not an error: the purchase was undone completely.
            return OrderStatus::Cancelled->value;
        }

        // The point of no return: the buyer has paid and is about to see the key. "Detached"
        // means that even a request to cancel the workflow does not interrupt this.
        yield Workflow::asyncDetached(fn () => yield $this->untilItWorks->completeOrder($orderId));

        return OrderStatus::Completed->value;
    }

    /**
     * @return ActivityProxy<PurchaseActivities>
     */
    private function activities(int $timeoutSeconds, RetryOptions $retries): ActivityProxy
    {
        return Workflow::newActivityStub(
            PurchaseActivities::class,
            ActivityOptions::new()
                ->withStartToCloseTimeout(CarbonInterval::seconds($timeoutSeconds))
                ->withRetryOptions($retries),
        );
    }

    private function retries(int $firstDelayMs, int $maxDelaySeconds): RetryOptions
    {
        return RetryOptions::new()
            // Without cascade(), the SDK (2.22) sends 1000 ms as 1 second plus 1000 ms.
            ->withInitialInterval(CarbonInterval::milliseconds($firstDelayMs)->cascade())
            ->withBackoffCoefficient(2)
            ->withMaximumInterval(CarbonInterval::seconds($maxDelaySeconds));
    }
}
