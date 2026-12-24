<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\KeyNotAssignable;

final class LicenseKey
{
    /** Null means the key is in stock. This is the only record of who owns the key. */
    public private(set) ?Order $order = null;

    public function __construct(
        public private(set) string $id,
        public private(set) Game $game,
        public private(set) KeyCode $code,
    ) {
    }

    public function reserveFor(Order $order): void
    {
        if (null !== $this->order && $this->order->id !== $order->id) {
            throw KeyNotAssignable::alreadyTaken($this->id);
        }

        if ($this->game->id !== $order->game->id) {
            throw KeyNotAssignable::wrongGame($this->id);
        }

        $this->order = $order;
    }

    public function release(): void
    {
        // The buyer has seen the code by now, so nobody else may get this key.
        if (OrderStatus::Completed === $this->order?->status) {
            throw KeyNotAssignable::alreadySold($this->id);
        }

        $this->order = null;
    }
}
