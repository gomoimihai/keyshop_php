<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Port\LicenseKeyRepository;
use App\Application\Port\OrderRepository;
use App\Domain\Event\OrderChanged;
use App\Domain\OrderStatus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Reveals the key: from this commit on, the buyer can read it. This cannot be undone.
 */
#[AsMessageHandler(bus: 'command.bus')]
final readonly class CompleteOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private LicenseKeyRepository $keys,
        #[Autowire(service: 'event.bus')]
        private MessageBusInterface $eventBus,
    ) {
    }

    public function __invoke(CompleteOrder $command): void
    {
        $order = $this->orders->getForUpdate($command->orderId);

        if (OrderStatus::Completed === $order->status) {
            return;
        }

        if (null === $this->keys->findByOrder($order)) {
            throw new \LogicException(\sprintf('Order %s has no key to reveal.', $order->id));
        }

        $order->complete();
        $this->eventBus->dispatch(new OrderChanged($order->id));
    }
}
