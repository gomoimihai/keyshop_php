<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Integration\DatabaseTestCase;

final class ListGamesTest extends DatabaseTestCase
{
    public function testListsGamesWithPriceAndOnlyTheStockThatIsStillAvailable(): void
    {
        $client = self::createClient();
        $this->resetDatabase();
        $soldOut = $this->givenGameWithKeys(0, 'Sold Out');
        $game = $this->givenGameWithKeys(3, 'Neon Drift');
        $order = $this->givenPendingOrder($game);
        $this->connection()->executeStatement(
            'UPDATE license_keys SET order_id = ? WHERE id = (SELECT id FROM license_keys LIMIT 1)',
            [$order->id],
        );

        $client->request('GET', '/games');

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['games' => [
                ['id' => $game->id, 'title' => 'Neon Drift', 'priceCents' => 1999, 'availableStock' => 2],
                ['id' => $soldOut->id, 'title' => 'Sold Out', 'priceCents' => 1999, 'availableStock' => 0],
            ]],
            json_decode((string) $client->getResponse()->getContent(), true),
        );
    }
}
