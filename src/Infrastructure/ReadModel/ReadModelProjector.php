<?php

declare(strict_types=1);

namespace App\Infrastructure\ReadModel;

use App\Domain\Event\OrderChanged;
use App\Domain\Event\StockChanged;
use App\Infrastructure\ProcessEvents\ProcessEvent;
use App\Infrastructure\ProcessEvents\ProcessEvents;
use App\Infrastructure\ProcessEvents\ProcessEventType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Copies the current state into the read model. Handling an event twice, or two events in the
 * wrong order, gives the same result.
 */
final readonly class ReadModelProjector
{
    public function __construct(private Connection $connection, private ProcessEvents $processEvents)
    {
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function onStockChanged(StockChanged $event): void
    {
        $this->refresh($event->gameId, <<<'SQL'
            INSERT INTO game_view (id, title, price_cents, available_stock)
            SELECT g.id, g.title, g.price_cents,
                   (SELECT COUNT(*) FROM license_keys k WHERE k.game_id = g.id AND k.order_id IS NULL)
            FROM games g
            WHERE g.id = :id
            ON CONFLICT (id) DO UPDATE SET
                title = EXCLUDED.title,
                price_cents = EXCLUDED.price_cents,
                available_stock = EXCLUDED.available_stock
            SQL);
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function onOrderChanged(OrderChanged $event): void
    {
        // Only a committed message can arrive here, and it was committed together with its change.
        $this->processEvents->report(ProcessEvent::ofPurchase(ProcessEventType::OutboxDelivered, $event->orderId));

        $this->refresh($event->orderId, <<<'SQL'
            INSERT INTO order_view (id, game_id, status, price_cents)
            SELECT id, game_id, status, price_cents FROM orders WHERE id = :id
            ON CONFLICT (id) DO UPDATE SET status = EXCLUDED.status
            SQL);

        $status = $this->connection->fetchOne('SELECT status FROM order_view WHERE id = ?', [$event->orderId]);
        if (\is_string($status)) {
            $this->processEvents->report(ProcessEvent::readModelUpdated($event->orderId, $status));
        }
    }

    private function refresh(string $id, string $sql): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($id, $sql): void {
            // One refresh per id at a time. Otherwise a slow projector could read the old state,
            // wait, and then overwrite the newer state that another one wrote meanwhile.
            $connection->executeStatement('SELECT pg_advisory_xact_lock(hashtextextended(:id, 0))', ['id' => $id]);
            $connection->executeStatement($sql, ['id' => $id]);
        });
    }
}
