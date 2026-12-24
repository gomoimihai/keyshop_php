<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A stopped worker cannot report that it stopped, so this asks it every second.
 *
 * It only sees whether the worker process runs. RoadRunner reports "healthy" even when it has
 * lost its connection to Temporal.
 */
#[AsCommand('app:watch-worker', 'Reports when the Temporal worker starts or stops. Runs until it is stopped.')]
final readonly class WatchWorkerCommand
{
    public function __construct(
        private ProcessEventStore $store,
        private ProcessEvents $events,
        #[Autowire(env: 'WORKER_HEALTH_URL')]
        private string $healthUrl,
    ) {
    }

    public function __invoke(): never
    {
        $known = null;

        while (true) {
            $status = $this->isRunning() ? 'online' : 'offline';

            if ($status !== $known) {
                $known ??= $this->lastReported();
                if ($status !== $known) {
                    $this->events->report(ProcessEvent::workerChanged($status));
                }
                $known = $status;
            }

            sleep(1);
        }
    }

    /**
     * Not with the HTTP client: it remembers an address for a minute, and a restarted container
     * gets a new one.
     */
    private function isRunning(): bool
    {
        $options = stream_context_create(['http' => ['timeout' => 1]]);

        return false !== @file_get_contents($this->healthUrl, context: $options);
    }

    private function lastReported(): ?string
    {
        try {
            return $this->store->latest(ProcessEventType::WorkerChanged)['status'] ?? null;
        } catch (\Throwable) {
            return null;
        }
    }
}
