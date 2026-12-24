<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Bus\Command;

/**
 * @implements Command<null>
 */
final readonly class CompleteOrder implements Command
{
    public function __construct(public string $orderId)
    {
    }
}
