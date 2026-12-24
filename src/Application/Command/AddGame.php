<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Bus\Command;

/**
 * Adds a game with random demo keys.
 *
 * @implements Command<string>
 */
final readonly class AddGame implements Command
{
    public function __construct(
        public string $title,
        public int $priceCents,
        public int $keys,
    ) {
    }
}
