<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Domain\Exception\OrderNotFound;
use App\Domain\Order;

interface OrderRepository
{
    /**
     * @throws OrderNotFound
     */
    public function get(string $orderId): Order;

    /**
     * Loads the order and locks its row until the transaction ends, so that two calls for the
     * same order run one after the other.
     *
     * @throws OrderNotFound
     */
    public function getForUpdate(string $orderId): Order;

    /**
     * @return bool false if an order with this id exists already, which is left unchanged
     */
    public function addIfAbsent(Order $order): bool;
}
