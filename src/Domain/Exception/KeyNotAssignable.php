<?php

declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * Names the key's id, never its code: exception messages end up in logs.
 */
final class KeyNotAssignable extends \DomainException
{
    public static function alreadyTaken(string $keyId): self
    {
        return new self(\sprintf('Key %s already belongs to another order.', $keyId));
    }

    public static function wrongGame(string $keyId): self
    {
        return new self(\sprintf('Key %s is for a different game than the order.', $keyId));
    }

    public static function alreadySold(string $keyId): self
    {
        return new self(\sprintf('Key %s has already been sold.', $keyId));
    }
}
