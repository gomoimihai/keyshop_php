<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Port\GameRepository;
use App\Application\Port\OrderRepository;
use App\Domain\Event\OrderChanged;
use App\Domain\Order;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class CreateOrderHandler
{
    public function __construct(
        private GameRepository $games,
        private OrderRepository $orders,
        #[Autowire(service: 'event.bus')]
        private MessageBusInterface $eventBus,
    ) {
    }

    public function __invoke(CreateOrder $command): void
    {
        $order = new Order($command->orderId, $this->games->get($command->gameId), $command->buyerEmail);

        if ($this->orders->addIfAbsent($order)) {
            $this->eventBus->dispatch(new OrderChanged($order->id));
        }
    }
}
