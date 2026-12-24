<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Port\GameRepository;
use App\Application\Port\OrderRepository;
use App\Domain\Event\OrderChanged;
use App\Domain\Order;
use App\Domain\OrderStatus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Undoes CreateOrder. Works whether the order was created, never was, or is still to come.
 */
#[AsMessageHandler(bus: 'command.bus')]
final readonly class CancelOrderHandler
{
    public function __construct(
        private GameRepository $games,
        private OrderRepository $orders,
        #[Autowire(service: 'event.bus')]
        private MessageBusInterface $eventBus,
    ) {
    }

    public function __invoke(CancelOrder $command): void
    {
        // Creating the order may have timed out and still arrive after us. Creating never
        // overwrites an existing order, so an order that starts out cancelled blocks it.
        $order = new Order($command->orderId, $this->games->get($command->gameId), $command->buyerEmail);
        $order->startCancelling();
        $order->cancel();

        if (!$this->orders->addIfAbsent($order)) {
            $order = $this->orders->getForUpdate($command->orderId);

            if (OrderStatus::Cancelled === $order->status) {
                return;
            }

            if (OrderStatus::Cancelling !== $order->status) {
                $order->startCancelling();
            }
            $order->cancel();
        }

        $this->eventBus->dispatch(new OrderChanged($order->id));
    }
}
