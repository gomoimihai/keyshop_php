<?php

declare(strict_types=1);

namespace App\Application\Query;

use App\Application\Bus\Query;

/**
 * @implements Query<list<GameListing>>
 */
final readonly class ListGames implements Query
{
}
