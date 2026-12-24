<?php

declare(strict_types=1);

namespace App\Infrastructure\Metrics;

use App\Infrastructure\CircuitBreaker\CircuitStatus;
use App\Infrastructure\CircuitBreaker\CircuitStorage;
use Doctrine\DBAL\Connection;
use Prometheus\CollectorRegistry;
use Prometheus\MetricFamilySamples;
use Prometheus\Storage\InMemory;

/**
 * What the system looks like at this moment. Nothing to count, so it is read when Prometheus asks.
 */
final readonly class SystemMetrics
{
    public function __construct(
        private Connection $connection,
        private CircuitStorage $circuits,
    ) {
    }

    /**
     * @return MetricFamilySamples[]
     */
    public function collect(): array
    {
        $registry = new CollectorRegistry(new InMemory(), false);

        // One series per state, and the current one is 1. A single number for the state would
        // need a legend to be read.
        $circuit = $registry->registerGauge('keyshop', 'circuit_state', '1 for the current state of the circuit breaker.', ['circuit', 'state']);
        $current = $this->circuits->load('payment')->status;
        foreach (CircuitStatus::cases() as $status) {
            $circuit->set($status === $current ? 1 : 0, ['payment', $status->value]);
        }

        $messages = $registry->registerGauge('keyshop', 'outbox_messages', 'Messages waiting for the projector, or given up by it.', ['queue']);
        $age = $registry->registerGauge('keyshop', 'outbox_oldest_message_age_seconds', 'How far the read model is behind.', ['queue']);
        foreach ($this->queues() as $queue) {
            $messages->set($queue['messages'], [$queue['name']]);
            $age->set($queue['age'], [$queue['name']]);
        }

        return $registry->getMetricFamilySamples();
    }

    /**
     * @return list<array{name: string, messages: int, age: int}>
     */
    private function queues(): array
    {
        // Starts from the two names, so that an empty queue is reported as 0 and not left out.
        /** @var list<array{name: string, messages: int, age: int}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT q.name,
                       COUNT(m.id) AS messages,
                       COALESCE(EXTRACT(EPOCH FROM (now() AT TIME ZONE 'UTC') - MIN(m.created_at)), 0)::int AS age
                FROM (VALUES ('events'), ('failed')) AS q (name)
                LEFT JOIN messenger_messages m ON m.queue_name = q.name
                GROUP BY q.name
                SQL,
        );

        return $rows;
    }
}
