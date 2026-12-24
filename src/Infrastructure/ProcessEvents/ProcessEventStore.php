<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

use Doctrine\DBAL\Connection;

/**
 * @phpstan-type StoredEvent array{id: string, orderId: string|null, sequence: int, type: string, step: string|null, attempt: int|null, maxAttempts: int|null, status: string|null, durationMs: int|null, nextAttemptAt: string|null, occurredAt: string}
 */
final readonly class ProcessEventStore
{
    private const string COLUMNS = <<<'SQL'
        id, order_id AS "orderId", sequence, type, step, attempt, max_attempts AS "maxAttempts", status,
        duration_ms AS "durationMs",
        to_char(next_attempt_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.MS"Z"') AS "nextAttemptAt",
        to_char(occurred_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.MS"Z"') AS "occurredAt"
        SQL;

    /**
     * @param Connection $eventsConnection its own connection: in Postgres, an error would abort
     *                                     the transaction of the purchase that reports the event
     */
    public function __construct(private Connection $eventsConnection)
    {
    }

    /**
     * @return StoredEvent|null the event with its sequence, or null if it was stored before
     */
    public function add(ProcessEvent $event): ?array
    {
        try {
            return $this->eventsConnection->transactional(static function (Connection $connection) use ($event): ?array {
                // The purchase is waiting for us, so never wait long, not even for a lock.
                $connection->executeStatement('SET LOCAL statement_timeout = 1000');
                // One writer per order at a time, so that sequences have no gaps and no duplicates.
                $connection->executeStatement(
                    'SELECT pg_advisory_xact_lock(hashtextextended(:stream, 1))',
                    ['stream' => $event->orderId ?? 'system'],
                );

                /** @var StoredEvent|false $row */
                $row = $connection->fetchAssociative(
                    <<<'SQL'
                        INSERT INTO process_events (
                            id, order_id, sequence, type, step, attempt, max_attempts, status, duration_ms,
                            next_attempt_at, occurred_at
                        )
                        SELECT :id, :orderId, COALESCE(MAX(sequence), 0) + 1, :type, :step, :attempt, :maxAttempts,
                               :status, :durationMs, :nextAttemptAt, :occurredAt
                        FROM process_events
                        WHERE order_id IS NOT DISTINCT FROM :orderId
                        ON CONFLICT (id) DO NOTHING
                        RETURNING
                        SQL.' '.self::COLUMNS,
                    [
                        'id' => $event->id,
                        'orderId' => $event->orderId,
                        'type' => $event->type->value,
                        'step' => $event->step,
                        'attempt' => $event->attempt,
                        'maxAttempts' => $event->maxAttempts,
                        'status' => $event->status,
                        'durationMs' => $event->durationMs,
                        'nextAttemptAt' => $event->nextAttemptAt?->format('Y-m-d H:i:s.uP'),
                        'occurredAt' => $event->occurredAt->format('Y-m-d H:i:s.uP'),
                    ],
                );

                return false === $row ? null : $row;
            });
        } catch (\Throwable $e) {
            // The connection may be broken. The next event then starts with a new one.
            $this->eventsConnection->close();

            throw $e;
        }
    }

    /**
     * @return list<StoredEvent>
     */
    public function ofOrder(string $orderId): array
    {
        /** @var list<StoredEvent> $rows */
        $rows = $this->eventsConnection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM process_events WHERE order_id = ? ORDER BY sequence',
            [$orderId],
        );

        return $rows;
    }

    /**
     * @return StoredEvent|null
     */
    public function latest(ProcessEventType $type): ?array
    {
        /** @var StoredEvent|false $row */
        $row = $this->eventsConnection->fetchAssociative(
            'SELECT '.self::COLUMNS.' FROM process_events WHERE type = ? ORDER BY sequence DESC LIMIT 1',
            [$type->value],
        );

        return false === $row ? null : $row;
    }
}
