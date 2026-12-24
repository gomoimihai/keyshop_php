<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\Bus\CommandBus;
use App\Application\Command\CreateOrder;
use App\Application\Port\PurchaseStarter;

/**
 * Temporary: only creates the order. Phase 5 replaces this with the Temporal workflow.
 */
final readonly class CreateOrderPurchaseStarter implements PurchaseStarter
{
    public function __construct(private CommandBus $commandBus)
    {
    }

    public function start(string $orderId, string $gameId, string $buyerEmail): void
    {
        $this->commandBus->execute(new CreateOrder($orderId, $gameId, $buyerEmail));
    }
}
