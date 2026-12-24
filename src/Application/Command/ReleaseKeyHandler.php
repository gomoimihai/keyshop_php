<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Port\LicenseKeyRepository;
use App\Application\Port\OrderRepository;
use App\Domain\Event\OrderChanged;
use App\Domain\Event\StockChanged;
use App\Domain\OrderStatus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Undoes ReserveKey. Works whether the reservation happened, never ran, or is still to come.
 */
#[AsMessageHandler(bus: 'command.bus')]
final readonly class ReleaseKeyHandler
{
    public function __construct(
        private OrderRepository $orders,
        private LicenseKeyRepository $keys,
        #[Autowire(service: 'event.bus')]
        private MessageBusInterface $eventBus,
    ) {
    }

    public function __invoke(ReleaseKey $command): void
    {
        $order = $this->orders->getForUpdate($command->orderId);

        // A reservation that timed out may still arrive after us. It only accepts a pending
        // order, so leaving "pending" now makes sure that it cannot take a key any more.
        if (OrderStatus::Cancelling !== $order->status && OrderStatus::Cancelled !== $order->status) {
            $order->startCancelling();
            $this->eventBus->dispatch(new OrderChanged($order->id));
        }

        $key = $this->keys->findByOrder($order);
        if (null !== $key) {
            $key->release();
            $this->eventBus->dispatch(new StockChanged($order->game->id));
        }
    }
}
