<?php

declare(strict_types=1);

namespace App\Application\Query;

final readonly class OrderDetails
{
    /**
     * @param string|null $key only for a completed order
     */
    public function __construct(
        public string $id,
        public OrderViewStatus $status,
        public ?string $gameId = null,
        public ?int $priceCents = null,
        #[\SensitiveParameter]
        public ?string $key = null,
    ) {
    }
}
