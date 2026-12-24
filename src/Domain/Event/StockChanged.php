<?php

declare(strict_types=1);

namespace App\Domain\Event;

/**
 * Says what changed, not the new value. The projector reads the current state itself, so
 * a repeated or late event cannot write an old value.
 */
final readonly class StockChanged
{
    public function __construct(public string $gameId)
    {
    }
}
