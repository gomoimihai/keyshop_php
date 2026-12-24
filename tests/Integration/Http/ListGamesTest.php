<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Application\Bus\CommandBus;
use App\Application\Command\ReserveKey;
use App\Domain\Event\StockChanged;
use App\Tests\Integration\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class ListGamesTest extends DatabaseTestCase
{
    public function testShowsTheOldStockUntilTheProjectorHasRun(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $this->resetDatabase();
        $game = $this->givenGameWithKeys(3);
        $this->eventBus()->dispatch(new StockChanged($game->id));
        $orderId = $this->givenPendingOrder($game)->id;
        $this->runProjector();

        self::getContainer()->get(CommandBus::class)->execute(new ReserveKey($orderId));

        self::assertSame(3, $this->shownStock($client), 'The key is taken, but the read model is stale.');
        $this->runProjector();
        self::assertSame(2, $this->shownStock($client));
    }

    public function testHandlingTheSameEventTwiceDoesNotChangeTheStock(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $this->resetDatabase();
        $game = $this->givenGameWithKeys(3);

        $this->eventBus()->dispatch(new StockChanged($game->id));
        $this->eventBus()->dispatch(new StockChanged($game->id));
        $this->runProjector();

        self::assertSame(3, $this->shownStock($client));
    }

    private function shownStock(KernelBrowser $client): int
    {
        $client->request('GET', '/games');
        self::assertResponseIsSuccessful();
        /** @var array{games: list<array{id: string, title: string, priceCents: int, availableStock: int}>} $body */
        $body = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertCount(1, $body['games']);
        self::assertSame('Neon Drift', $body['games'][0]['title']);
        self::assertSame(1999, $body['games'][0]['priceCents']);

        return $body['games'][0]['availableStock'];
    }
}
