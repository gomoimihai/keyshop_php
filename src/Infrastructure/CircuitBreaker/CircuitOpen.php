<?php

declare(strict_types=1);

namespace App\Infrastructure\CircuitBreaker;

final class CircuitOpen extends \RuntimeException
{
    public function __construct(string $name, public readonly int $retryAfterMs)
    {
        parent::__construct(\sprintf('The circuit "%s" is open.', $name));
    }
}
