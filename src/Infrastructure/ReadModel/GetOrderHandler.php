<?php

declare(strict_types=1);

namespace App\Infrastructure\ReadModel;

use App\Application\Query\GetOrder;
use App\Application\Query\OrderDetails;
use App\Application\Query\OrderViewStatus;
use App\Domain\Exception\OrderNotFound;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class GetOrderHandler
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * STALE: the status may lag behind the real order until the projector catches up.
     */
    public function __invoke(GetOrder $query): OrderDetails
    {
        /** @var array{game_id: string, status: string, price_cents: int}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT game_id, status, price_cents FROM order_view WHERE id = ?',
            [$query->orderId],
        );

        if (false === $row) {
            return $this->isAccepted($query->orderId)
                ? new OrderDetails($query->orderId, OrderViewStatus::Accepted)
                : throw OrderNotFound::withId($query->orderId);
        }

        $status = OrderViewStatus::from($row['status']);

        return new OrderDetails(
            $query->orderId,
            $status,
            $row['game_id'],
            $row['price_cents'],
            OrderViewStatus::Completed === $status ? $this->soldKey($query->orderId) : null,
        );
    }

    private function isAccepted(string $orderId): bool
    {
        return false !== $this->connection->fetchOne('SELECT 1 FROM order_requests WHERE order_id = ?', [$orderId]);
    }

    /**
     * The one read that goes to the real tables, so that the secret is stored only once. It
     * checks the real status again: the read model alone never decides to reveal a key.
     */
    private function soldKey(string $orderId): ?string
    {
        /** @var string|false $code */
        $code = $this->connection->fetchOne(
            <<<'SQL'
                SELECT k.code
                FROM license_keys k
                JOIN orders o ON o.id = k.order_id
                WHERE o.id = ? AND o.status = 'completed'
                SQL,
            [$orderId],
        );

        return false === $code ? null : $code;
    }
}
