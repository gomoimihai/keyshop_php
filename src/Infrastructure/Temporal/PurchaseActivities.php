<?php

declare(strict_types=1);

namespace App\Infrastructure\Temporal;

use Temporal\Activity\ActivityInterface;
use Temporal\Activity\ActivityMethod;

/**
 * The steps of a purchase and their compensations. Temporal may run any of them more than once,
 * so all of them are idempotent. They return nothing: results would be stored in the history.
 */
#[ActivityInterface(prefix: 'Purchase.')]
interface PurchaseActivities
{
    #[ActivityMethod]
    public function createOrder(PurchaseInput $input): void;

    #[ActivityMethod]
    public function cancelOrder(PurchaseInput $input): void;

    #[ActivityMethod]
    public function reserveKey(string $orderId): void;

    #[ActivityMethod]
    public function releaseKey(string $orderId): void;

    #[ActivityMethod]
    public function charge(string $orderId): void;

    #[ActivityMethod]
    public function refund(string $orderId): void;

    #[ActivityMethod]
    public function completeOrder(string $orderId): void;
}
