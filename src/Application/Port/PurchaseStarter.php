<?php

declare(strict_types=1);

namespace App\Application\Port;

/**
 * Starts the purchase process. Starting the same order twice must have no extra effect.
 */
interface PurchaseStarter
{
    public function start(string $orderId, string $gameId, string $buyerEmail): void;
}
