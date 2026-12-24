<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Bus\Command;

/**
 * @implements Command<null>
 */
final readonly class StartPurchase implements Command
{
    public function __construct(
        public string $orderId,
        public string $gameId,
        public string $buyerEmail,
    ) {
    }
}
