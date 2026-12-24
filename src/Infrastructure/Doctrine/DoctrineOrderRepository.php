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

    public function getForUpdate(string $orderId): Order
    {
        return $this->entityManager->find(Order::class, $orderId, LockMode::PESSIMISTIC_WRITE)
            ?? throw OrderNotFound::withId($orderId);
    }
}
