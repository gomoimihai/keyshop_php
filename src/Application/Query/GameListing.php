<?php

declare(strict_types=1);

namespace App\Application\Query;

final readonly class GameListing
{
    public function __construct(
        public string $id,
        public string $title,
        public int $priceCents,
        public int $availableStock,
    ) {
    }
}
