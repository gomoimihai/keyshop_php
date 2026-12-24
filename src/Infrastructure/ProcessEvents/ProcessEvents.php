<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Reports what happens to the visualizer. A purchase must never notice it, so every error ends
 * here, in the log.
 */
final readonly class ProcessEvents
{
    public const string TOPIC = 'process-events';

    public function __construct(
        private ProcessEventStore $store,
        private HubInterface $hub,
        private LoggerInterface $logger,
    ) {
    }

    public function report(ProcessEvent $event): void
    {
        try {
            // Store first. A browser that misses the live message finds the event in the history.
            $stored = $this->store->add($event);

            if (null !== $stored) {
                $this->hub->publish(new Update(self::TOPIC, json_encode($stored, \JSON_THROW_ON_ERROR), id: $event->id));
            }
        } catch (\Throwable $e) {
            $this->logger->error('Could not report a process event.', ['type' => $event->type->value, 'exception' => $e]);
        }
    }
}
