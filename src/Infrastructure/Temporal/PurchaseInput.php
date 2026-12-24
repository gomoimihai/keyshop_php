<?php

declare(strict_types=1);

namespace App\Infrastructure\Temporal;

/**
 * Temporal stores this in the workflow's history, so it must never contain a game key.
 */
final readonly class PurchaseInput
{
    public function __construct(
        public string $orderId,
        public string $gameId,
        public string $buyerEmail,
    ) {
    }
}
