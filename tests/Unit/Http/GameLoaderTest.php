<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Application\Bus\QueryBus;
use App\Application\Query\GameListing;
use App\Application\Query\ListGames;
use App\Http\GraphQl\GameLoader;
use GraphQL\Deferred;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

final class GameLoaderTest extends TestCase
{
    public function testManyOrdersNeedOneQueryForTheirGames(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->with(new ListGames(['a', 'b']))
            ->willReturnCallback(static fn (object $query): Envelope => new Envelope($query, [new HandledStamp(
                [new GameListing('a', 'Neon Drift', 1999, 3), new GameListing('b', 'Star Forge', 999, 1)],
                'handler',
            )]));
        $loader = new GameLoader(new QueryBus($bus));

        $games = [$loader->load('a'), $loader->load('b'), $loader->load('a')];
        Deferred::runQueue();

        self::assertSame(['Neon Drift', 'Star Forge', 'Neon Drift'], array_map(
            static fn (Deferred $game): mixed => $game->result instanceof GameListing ? $game->result->title : null,
            $games,
        ));
    }
}
