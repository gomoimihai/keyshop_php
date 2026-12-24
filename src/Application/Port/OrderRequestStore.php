<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Application\Exception\IdempotencyKeyReused;

interface OrderRequestStore
{
    /**
     * Links the key to the proposed order id, unless the key is already linked to one.
     *
     * @return string the order id this key belongs to: the proposed one, or an earlier one
     *
     * @throws IdempotencyKeyReused when the key was first used with a different request
     */
    public function claim(string $idempotencyKey, string $requestHash, string $proposedOrderId): string;
}
