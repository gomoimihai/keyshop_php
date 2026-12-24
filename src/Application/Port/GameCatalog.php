<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Application\Query\GameListing;

interface GameCatalog
{
    /**
     * @return list<GameListing>
     */
    public function list(): array;
}
