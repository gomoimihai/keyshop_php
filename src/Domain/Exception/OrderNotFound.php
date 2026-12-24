<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class OrderNotFound extends \DomainException
{
    public static function withId(string $orderId): self
    {
        return new self(\sprintf('Order %s does not exist.', $orderId));
    }
}
