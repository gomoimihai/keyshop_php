<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\Application\Exception\CardDeclined;
use App\Application\Exception\PaymentUnavailable;
use App\Domain\Exception\OutOfStock;
use App\Infrastructure\Temporal\PurchaseActivities;
use App\Infrastructure\Temporal\PurchaseInput;
use Carbon\CarbonInterval;
use Temporal\Exception\Failure\ApplicationFailure;

/**
 * Does what the test wrote into Redis, and notes every call there. Redis is needed because the
 * activities run in another process than the test.
 */
final readonly class ScriptedActivities implements PurchaseActivities
{
    public function __construct(private \Redis $redis)
    {
    }

    public function createOrder(PurchaseInput $input): void
    {
        $this->play('createOrder', $input->orderId);
    }

    public function cancelOrder(PurchaseInput $input): void
    {
        $this->play('cancelOrder', $input->orderId);
    }

    public function reserveKey(string $orderId): void
    {
        $this->play('reserveKey', $orderId);
    }

    public function releaseKey(string $orderId): void
    {
        $this->play('releaseKey', $orderId);
    }

    public function charge(string $orderId): void
    {
        $this->play('charge', $orderId);
    }

    public function refund(string $orderId): void
    {
        $this->play('refund', $orderId);
    }

    public function completeOrder(string $orderId): void
    {
        $this->play('completeOrder', $orderId);
    }

    /**
     * Takes the next scripted outcome of this activity. Without one, the activity succeeds.
     */
    private function play(string $activity, string $orderId): void
    {
        $this->redis->rPush('calls:'.$orderId, $activity);

        match ($outcome = $this->redis->lPop('script:'.$orderId.':'.$activity)) {
            false => null,
            'timeout' => throw new PaymentUnavailable('No answer.'),
            'crash' => throw new \RuntimeException('Something broke.'),
            'declined' => throw new CardDeclined(),
            'out of stock' => throw OutOfStock::forGame('game-1'),
            'circuit open' => throw new ApplicationFailure('Circuit open.', PaymentUnavailable::class, false, nextRetryDelay: CarbonInterval::milliseconds(7500)->cascade()),
            default => throw new \LogicException(\sprintf('Unknown outcome "%s".', get_debug_type($outcome))),
        };
    }
}
