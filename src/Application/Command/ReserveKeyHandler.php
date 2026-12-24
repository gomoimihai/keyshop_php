<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Port\LicenseKeyRepository;
use App\Application\Port\OrderRepository;
use App\Domain\Event\OrderChanged;
use App\Domain\Event\StockChanged;
use App\Domain\Exception\OutOfStock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The command bus runs this in a transaction. The row locks last exactly as long as it does.
 */
#[AsMessageHandler(bus: 'command.bus')]
final readonly class ReserveKeyHandler
{
    public function __construct(
        private OrderRepository $orders,
        private LicenseKeyRepository $keys,
        #[Autowire(service: 'event.bus')]
        private MessageBusInterface $eventBus,
    ) {
    }

    /**
     * @throws OutOfStock
     */
    public function __invoke(ReserveKey $command): void
    {
        $order = $this->orders->getForUpdate($command->orderId);

        // A retry of a call that already succeeded. Taking a second key would lose stock.
        if (null !== $this->keys->findByOrder($order)) {
            return;
        }

        // Before touching the stock, so that a cancelled order never takes a key.
        $order->markReserved();

        $key = $this->keys->lockAvailable($order->game) ?? throw OutOfStock::forGame($order->game->id);
        $key->reserveFor($order);

        $this->eventBus->dispatch(new OrderChanged($order->id));
        $this->eventBus->dispatch(new StockChanged($order->game->id));
    }
}
