<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidOrderTransition;

final class Order
{
    public private(set) OrderStatus $status = OrderStatus::Pending;

    /** The price when the order was placed. Later price changes must not affect it. */
    public private(set) int $priceCents;

    public function __construct(
        public private(set) string $id,
        public private(set) Game $game,
        public private(set) string $buyerEmail,
    ) {
        $this->priceCents = $game->priceCents;
    }

    public function markReserved(): void
    {
        $this->become(OrderStatus::Reserved);
    }

    public function complete(): void
    {
        $this->become(OrderStatus::Completed);
    }

    public function startCancelling(): void
    {
        $this->become(OrderStatus::Cancelling);
    }

    public function cancel(): void
    {
        $this->become(OrderStatus::Cancelled);
    }

    private function become(OrderStatus $next): void
    {
        if (!$this->status->canBecome($next)) {
            throw InvalidOrderTransition::between($this->status, $next);
        }

        $this->status = $next;
    }
}
