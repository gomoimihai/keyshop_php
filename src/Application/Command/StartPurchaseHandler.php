<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Port\PurchaseStarter;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class StartPurchaseHandler
{
    public function __construct(private PurchaseStarter $starter)
    {
    }

    public function __invoke(StartPurchase $command): void
    {
        $this->starter->start($command->orderId, $command->gameId, $command->buyerEmail);
    }
}
