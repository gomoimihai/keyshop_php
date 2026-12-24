<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

use App\Application\Port\PurchaseStarter;
use App\Infrastructure\Temporal\TemporalPurchaseStarter;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Reports that Temporal has the purchase, from which moment on it cannot get lost. No worker
 * needs to run for that, so the workflow itself may start much later.
 */
#[AsDecorator(TemporalPurchaseStarter::class)]
final readonly class ReportAcceptedRequests implements PurchaseStarter
{
    public function __construct(
        #[AutowireDecorated]
        private PurchaseStarter $inner,
        private ProcessEvents $events,
    ) {
    }

    public function start(string $orderId, string $gameId, string $buyerEmail): void
    {
        $this->inner->start($orderId, $gameId, $buyerEmail);

        $this->events->report(ProcessEvent::ofPurchase(ProcessEventType::RequestAccepted, $orderId));
    }
}
