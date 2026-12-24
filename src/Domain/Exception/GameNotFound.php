<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class GameNotFound extends \DomainException
{
    public static function withId(string $gameId): self
    {
        return new self(\sprintf('Game %s does not exist.', $gameId));
    }
}
