<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Application\Exception\CardDeclined;
use App\Application\Exception\PaymentRejected;
use App\Application\Exception\PaymentUnavailable;

/**
 * Both calls use the order id as the idempotency key, so repeating them is safe.
 */
interface PaymentGateway
{
    /**
     * @return bool true if the provider knew this charge already and only repeated its answer
     *
     * @throws CardDeclined
     * @throws PaymentRejected
     * @throws PaymentUnavailable
     */
    public function charge(string $orderId, int $amountCents): bool;

    /**
     * Also safe if the order was never charged: a later charge is then refused.
     *
     * @throws PaymentRejected
     * @throws PaymentUnavailable
     */
    public function refund(string $orderId): void;
}
