<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Domain\Exception\GameNotFound;
use App\Domain\Game;

interface GameRepository
{
    /**
     * @throws GameNotFound
     */
    public function get(string $gameId): Game;
}
