<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class OutOfStock extends \DomainException
{
    public static function forGame(string $gameId): self
    {
        return new self(\sprintf('Game %s has no available key.', $gameId));
    }
}
