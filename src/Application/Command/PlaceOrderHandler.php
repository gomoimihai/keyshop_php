<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Port\GameRepository;
use App\Application\Port\OrderRequestStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class PlaceOrderHandler
{
    public function __construct(
        private GameRepository $games,
        private OrderRequestStore $requests,
        #[Autowire(service: 'command.bus')]
        private MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(PlaceOrder $command): string
    {
        $this->games->get($command->gameId);

        $orderId = $this->requests->claim(
            $command->idempotencyKey,
            $command->fingerprint(),
            // Random, not time-based: whoever knows this id can read the key once it is sold.
            Uuid::v4()->toString(),
        );

        // The stamp delays this until our transaction is committed. Starting earlier could
        // leave a running purchase whose idempotency record was rolled back.
        // It also runs for a repeated request: the first one may have crashed right here.
        $this->commandBus->dispatch(new Envelope(
            new StartPurchase($orderId, $command->gameId, $command->buyerEmail),
            [new DispatchAfterCurrentBusStamp()],
        ));

        return $orderId;
    }
}
