<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Application\Port\OrderRepository;
use App\Domain\Exception\OrderNotFound;
use App\Domain\Order;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineOrderRepository implements OrderRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(string $orderId): Order
    {
        return $this->entityManager->find(Order::class, $orderId) ?? throw OrderNotFound::withId($orderId);
    }

    public function getForUpdate(string $orderId): Order
    {
        return $this->entityManager->find(Order::class, $orderId, LockMode::PESSIMISTIC_WRITE)
            ?? throw OrderNotFound::withId($orderId);
    }

    public function addIfAbsent(Order $order): bool
    {
        // Plain SQL, because persist() would fail with a constraint error if two attempts
        // overlap. Here the second attempt is simply told that the order exists.
        return 1 === $this->entityManager->getConnection()->executeStatement(
            <<<'SQL'
                INSERT INTO orders (id, game_id, buyer_email, price_cents, status)
                VALUES (?, ?, ?, ?, ?)
                ON CONFLICT (id) DO NOTHING
                SQL,
            [$order->id, $order->game->id, $order->buyerEmail, $order->priceCents, $order->status->value],
        );
    }
}
