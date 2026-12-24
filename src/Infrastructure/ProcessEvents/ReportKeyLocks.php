<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

use App\Application\Port\LicenseKeyRepository;
use App\Domain\LicenseKey;
use App\Domain\Order;
use App\Infrastructure\Doctrine\DoctrineLicenseKeyRepository;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Reports that an order holds the lock on a key. It says which order, and never which key.
 */
#[AsDecorator(DoctrineLicenseKeyRepository::class)]
final readonly class ReportKeyLocks implements LicenseKeyRepository
{
    public function __construct(
        #[AutowireDecorated]
        private LicenseKeyRepository $inner,
        private ProcessEvents $events,
    ) {
    }

    public function findByOrder(Order $order): ?LicenseKey
    {
        return $this->inner->findByOrder($order);
    }

    public function lockAvailable(Order $order): ?LicenseKey
    {
        $key = $this->inner->lockAvailable($order);

        if (null !== $key) {
            $this->events->report(ProcessEvent::ofPurchase(ProcessEventType::KeyLocked, $order->id));
        }

        return $key;
    }
}
