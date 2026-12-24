<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

use App\Infrastructure\Metrics\PurchaseMetrics;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Reports what happens to the visualizer and to the metrics. A purchase must never notice it, so every error ends
 * here, in the log.
 */
final readonly class ProcessEvents
{
    public const string TOPIC = 'process-events';

    public function __construct(
        private ProcessEventStore $store,
        private HubInterface $hub,
        private PurchaseMetrics $metrics,
        private LoggerInterface $logger,
    ) {
    }

    public function report(ProcessEvent $event): void
    {
        // If it cannot be stored we cannot know, and counting twice is better than not at all.
        $isNew = true;

        try {
            // Store first. A browser that misses the live message finds the event in the history.
            $stored = $this->store->add($event);

            $isNew = null !== $stored;
            if (null !== $stored) {
                $this->hub->publish(new Update(self::TOPIC, json_encode($stored, \JSON_THROW_ON_ERROR), id: $event->id));
            }
        } catch (\Throwable $e) {
            $this->logger->error('Could not report a process event.', ['type' => $event->type->value, 'exception' => $e]);
        }

        if ($isNew) {
            $this->metrics->record($event);
        }
    }
}
