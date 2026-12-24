<?php

declare(strict_types=1);

namespace App\Http\GraphQl;

use App\Application\Bus\QueryBus;
use App\Application\Query\GameListing;
use App\Application\Query\ListGames;
use GraphQL\Deferred;

/**
 * Loads the games of many orders with one query. Same idea as DataLoader in Node: collect the
 * ids first, and ask the database once nothing else is left to do.
 *
 * Keeps what it has loaded, so create a new one for each request.
 */
final class GameLoader
{
    /** @var array<string, true> */
    private array $wanted = [];
    /** @var array<string, GameListing> */
    private array $loaded = [];

    public function __construct(private readonly QueryBus $queryBus)
    {
    }

    public function load(string $id): Deferred
    {
        $this->wanted[$id] = true;

        // Runs after all other fields have been resolved, so by then every id is known.
        return new Deferred(function () use ($id): ?GameListing {
            $missing = array_keys(array_diff_key($this->wanted, $this->loaded));
            $this->wanted = [];
            if ([] !== $missing) {
                foreach ($this->queryBus->ask(new ListGames($missing)) as $game) {
                    $this->loaded[$game->id] = $game;
                }
            }

            return $this->loaded[$id] ?? null;
        });
    }
}
