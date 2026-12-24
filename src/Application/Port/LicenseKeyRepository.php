<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Domain\Game;
use App\Domain\LicenseKey;
use App\Domain\Order;

interface LicenseKeyRepository
{
    public function findByOrder(Order $order): ?LicenseKey;

    /**
     * Picks a key that is in stock and that no other transaction is working on, and locks it
     * until the transaction ends.
     */
    public function lockAvailable(Game $game): ?LicenseKey;
}
