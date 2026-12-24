<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

use App\Application\Port\OrderRequestStore;
use App\Infrastructure\Doctrine\DbalOrderRequestStore;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Reports a request whose idempotency key is already known. Getting another order id than the
 * proposed one back is the proof.
 */
#[AsDecorator(DbalOrderRequestStore::class)]
final readonly class ReportRepeatedRequests implements OrderRequestStore
{
    public function __construct(
        #[AutowireDecorated]
        private OrderRequestStore $inner,
        private ProcessEvents $events,
    ) {
    }

    public function claim(string $idempotencyKey, string $requestHash, string $proposedOrderId): string
    {
        $orderId = $this->inner->claim($idempotencyKey, $requestHash, $proposedOrderId);

        if ($orderId !== $proposedOrderId) {
            $this->events->report(ProcessEvent::ofPurchase(ProcessEventType::RequestRepeated, $orderId));
        }

        return $orderId;
    }
}
