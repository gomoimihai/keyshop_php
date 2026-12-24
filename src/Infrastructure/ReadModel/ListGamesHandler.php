<?php

declare(strict_types=1);

namespace App\Infrastructure\ReadModel;

use App\Application\Query\GameListing;
use App\Application\Query\ListGames;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class ListGamesHandler
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * STALE: the stock may already be lower. It is only a hint for the buyer, and
     * ReserveKeyHandler checks the real stock.
     *
     * @return list<GameListing>
     */
    public function __invoke(ListGames $query): array
    {
        /** @var list<array{id: string, title: string, price_cents: int, available_stock: int}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, title, price_cents, available_stock FROM game_view'
                .(null === $query->ids ? '' : ' WHERE id IN (?)')
                .' ORDER BY title',
            null === $query->ids ? [] : [$query->ids],
            null === $query->ids ? [] : [ArrayParameterType::STRING],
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
