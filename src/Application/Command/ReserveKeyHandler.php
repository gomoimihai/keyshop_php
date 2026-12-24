<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Port\LicenseKeyRepository;
use App\Application\Port\OrderRepository;
use App\Domain\Exception\OutOfStock;

/**
 * Must run inside a transaction: the row locks last exactly as long as it does.
 */
final readonly class ReserveKeyHandler
{
    public function __construct(
        private OrderRepository $orders,
        private LicenseKeyRepository $keys,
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
    }
}
