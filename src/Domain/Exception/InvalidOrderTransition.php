<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\OrderStatus;

final class InvalidOrderTransition extends \DomainException
{
    public static function between(OrderStatus $from, OrderStatus $to): self
    {
        return new self(\sprintf('An order cannot go from "%s" to "%s".', $from->value, $to->value));
    }
}
