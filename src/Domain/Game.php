<?php

declare(strict_types=1);

namespace App\Domain;

final class Game
{
    public function __construct(
        public private(set) string $id,
        public private(set) string $title,
        public private(set) int $priceCents,
    ) {
        if ($priceCents <= 0) {
            throw new \InvalidArgumentException('A game must have a positive price.');
        }
    }
}
