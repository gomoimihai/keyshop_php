<?php

declare(strict_types=1);

namespace App\Infrastructure\Metrics;

use App\Infrastructure\ProcessEvents\ProcessEvent;
use App\Infrastructure\ProcessEvents\ProcessEventType;
use Prometheus\CollectorRegistry;
use Prometheus\MetricFamilySamples;
use Prometheus\Storage\Redis as RedisStorage;
use Psr\Log\LoggerInterface;

/**
 * Counts what happens to purchases, for Prometheus.
 *
 * The numbers are in Redis, because every PHP process has its own memory. In Node, prom-client
 * can keep them in the one process that also answers /metrics.
 *
 * No label ever holds an order id: each new value would be a new time series, forever.
 */
final class PurchaseMetrics
{
    /** In seconds. The payment client gives up after 3, and Temporal after 10. */
    private const array BUCKETS = [0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1, 2, 3, 5, 10];

    private ?CollectorRegistry $registry = null;

    public function __construct(
        private readonly \Redis $redis,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Never throws: a purchase must not fail because it could not be counted.
     */
    public function record(ProcessEvent $event): void
    {
        try {
            match ($event->type) {
                ProcessEventType::RequestAccepted => $this->countAccepted(),
                ProcessEventType::WorkflowCompleted => $this->countFinished('completed'),
                ProcessEventType::WorkflowFailed => $this->countFinished('cancelled'),
                ProcessEventType::StepSucceeded, ProcessEventType::CompensationSucceeded => $this->observeStep($event, 'succeeded'),
                ProcessEventType::StepRetrying => $this->observeStep($event, 'retrying'),
                ProcessEventType::StepFailed => $this->observeStep($event, 'failed'),
                default => null,
            };
        } catch (\Throwable $e) {
            $this->logger->error('Could not record a metric.', ['type' => $event->type->value, 'exception' => $e]);
        }
    }

    /**
     * @return MetricFamilySamples[]
     */
    public function collect(): array
    {
        return $this->registry()->getMetricFamilySamples();
    }

    private function countAccepted(): void
    {
        $this->registry()
            ->getOrRegisterCounter('keyshop', 'purchases_accepted_total', 'Purchases that Temporal has taken over.')
            ->inc();
    }

    private function countFinished(string $result): void
    {
        $this->registry()
            ->getOrRegisterCounter('keyshop', 'purchases_finished_total', 'Purchases that reached their end.', ['result'])
            ->inc([$result]);
    }

    private function observeStep(ProcessEvent $event, string $result): void
    {
        $step = (string) $event->step;

        $this->registry()
            ->getOrRegisterHistogram('keyshop', 'step_duration_seconds', 'Duration of each attempt of a step.', ['step', 'result'], self::BUCKETS)
            ->observe(($event->durationMs ?? 0) / 1000, [$step, $result]);

        if (null !== $event->status) {
            $this->registry()
                ->getOrRegisterCounter('keyshop', 'step_failures_total', 'Failed attempts by reason.', ['step', 'reason'])
                ->inc([$step, $event->status]);
        }
    }

    /**
     * On first use and not in the constructor, so that an unreachable Redis fails inside the try.
     */
    private function registry(): CollectorRegistry
    {
        return $this->registry ??= new CollectorRegistry(RedisStorage::fromExistingConnection($this->redis), false);
    }
}
