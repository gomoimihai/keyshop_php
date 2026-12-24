<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

use App\Application\Port\PaymentGateway;
use App\Infrastructure\Payment\HttpPaymentGateway;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Reports when the provider recognised a charge and did not take the money again.
 */
#[AsDecorator(HttpPaymentGateway::class)]
final readonly class ReportRepeatedCharges implements PaymentGateway
{
    public function __construct(
        #[AutowireDecorated]
        private PaymentGateway $inner,
        private ProcessEvents $events,
    ) {
    }

    public function charge(string $orderId, int $amountCents): bool
    {
        $isRepeat = $this->inner->charge($orderId, $amountCents);

        if ($isRepeat) {
            $this->events->report(ProcessEvent::ofPurchase(ProcessEventType::ChargeRecognised, $orderId));
        }

        return $isRepeat;
    }

    public function refund(string $orderId): void
    {
        $this->inner->refund($orderId);
    }
}
