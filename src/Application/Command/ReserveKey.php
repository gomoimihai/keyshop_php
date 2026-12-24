<?php

declare(strict_types=1);

namespace App\Application\Command;

final readonly class ReserveKey
{
    public function __construct(public string $orderId)
    {
    }
}
