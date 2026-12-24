<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Application\Exception\IdempotencyKeyReused;
use App\Application\Port\OrderRequestStore;
use Doctrine\DBAL\Connection;

final readonly class DbalOrderRequestStore implements OrderRequestStore
{
    public function __construct(private Connection $connection)
    {
    }

    public function claim(string $idempotencyKey, string $requestHash, string $proposedOrderId): string
    {
        // If another transaction is inserting the same key, Postgres waits here for it to
        // finish. The SELECT below then sees its row, so both requests get the same order id.
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO order_requests (idempotency_key, request_hash, order_id)
                VALUES (?, ?, ?)
                ON CONFLICT (idempotency_key) DO NOTHING
                SQL,
            [$idempotencyKey, $requestHash, $proposedOrderId],
        );

        /** @var array{request_hash: string, order_id: string} $request */
        $request = $this->connection->fetchAssociative(
            'SELECT request_hash, order_id FROM order_requests WHERE idempotency_key = ?',
            [$idempotencyKey],
        );

        if ($request['request_hash'] !== $requestHash) {
            throw new IdempotencyKeyReused();
        }

        return $request['order_id'];
    }
}
