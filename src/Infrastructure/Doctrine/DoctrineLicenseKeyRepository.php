<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Application\Port\LicenseKeyRepository;
use App\Domain\Game;
use App\Domain\LicenseKey;
use App\Domain\Order;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineLicenseKeyRepository implements LicenseKeyRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function findByOrder(Order $order): ?LicenseKey
    {
        return $this->entityManager->getRepository(LicenseKey::class)->findOneBy(['order' => $order]);
    }

    public function lockAvailable(Game $game): ?LicenseKey
    {
        // Plain SQL, because Doctrine's query language has no SKIP LOCKED. FOR UPDATE gives
        // each key to one transaction at a time. SKIP LOCKED makes the others take the next
        // key at once, where they would otherwise queue behind the same row.
        $id = $this->entityManager->getConnection()->fetchOne(
            <<<'SQL'
                SELECT id
                FROM license_keys
                WHERE game_id = :game AND order_id IS NULL
                LIMIT 1
                FOR UPDATE SKIP LOCKED
                SQL,
            ['game' => $game->id],
        );

        return false === $id ? null : $this->entityManager->find(LicenseKey::class, $id);
    }
}
