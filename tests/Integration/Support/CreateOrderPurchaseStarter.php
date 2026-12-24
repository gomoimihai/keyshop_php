<?php

declare(strict_types=1);

namespace App\Tests\Integration\Support;

use App\Application\Bus\CommandBus;
use App\Application\Command\CreateOrder;
use App\Application\Port\PurchaseStarter;

/**
 * Creates the order at once, without the rest of the purchase.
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
