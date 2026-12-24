<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Bus\Command;

/**
 * Carries the whole order, because the order may not exist yet when it is cancelled.
 *
 * @implements Command<null>
 */
final readonly class CancelOrder implements Command
{
    public function __construct(
        public string $orderId,
        public string $gameId,
        public string $buyerEmail,
    ) {
    }
}
