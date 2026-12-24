<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Application\Port\GameCatalog;
use App\Application\Query\GameListing;
use Doctrine\DBAL\Connection;

/**
 * Counts the real stock on every call. Phase 3 replaces this with a read model.
 */
final readonly class DbalGameCatalog implements GameCatalog
{
    public function __construct(private Connection $connection)
    {
    }

    public function list(): array
    {
        /** @var list<array{id: string, title: string, price_cents: int, available_stock: int}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT g.id, g.title, g.price_cents, COUNT(k.id) AS available_stock
                FROM games g
                LEFT JOIN license_keys k ON k.game_id = g.id AND k.order_id IS NULL
                GROUP BY g.id
                ORDER BY g.title
                SQL,
        );

        return array_map(
            static fn (array $row): GameListing => new GameListing(
                $row['id'],
                $row['title'],
                $row['price_cents'],
                $row['available_stock'],
            ),
            $rows,
        );
    }
}
