<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Game;
use App\Domain\KeyCode;
use App\Domain\LicenseKey;
use App\Domain\Order;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

abstract class DatabaseTestCase extends WebTestCase
{
    /**
     * Tables are emptied, not wrapped in a rolled back transaction: the concurrency tests use
     * other processes, and those only see committed rows.
     */
    protected function resetDatabase(): void
    {
        $this->connection()->executeStatement(
            'TRUNCATE games, orders, license_keys, order_requests, game_view, order_view, process_events, messenger_messages',
        );
    }

    /**
     * Handles the waiting events the way the projector container does. Until a test calls
     * this, the read model is stale. Afterwards, load entities again: the worker detaches
     * them, so that no message sees old objects from the previous one.
     */
    protected function runProjector(): void
    {
        $waiting = $this->connection()->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'events'");
        self::assertIsInt($waiting);
        self::assertGreaterThan(0, $waiting, 'There are no events to project.');

        self::assertNotNull(self::$kernel);
        $application = new Application(self::$kernel);
        $command = new CommandTester($application->find('messenger:consume'));
        $command->execute(['receivers' => ['events'], '--limit' => $waiting, '--time-limit' => 10]);

        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM messenger_messages'));
    }

    protected function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    protected function eventBus(): MessageBusInterface
    {
        return self::getContainer()->get('event.bus');
    }

    protected function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    protected function givenGameWithKeys(int $keys, string $title = 'Neon Drift'): Game
    {
        $game = new Game(Uuid::v7()->toString(), $title, 1999);
        $this->entityManager()->persist($game);

        for ($i = 0; $i < $keys; ++$i) {
            $id = Uuid::v7()->toString();
            $this->entityManager()->persist(new LicenseKey($id, $game, new KeyCode('CODE-'.$id)));
        }

        $this->entityManager()->flush();

        return $game;
    }

    protected function givenPendingOrder(Game $game): Order
    {
        $order = new Order(Uuid::v4()->toString(), $game, 'buyer@example.com');
        $this->entityManager()->persist($order);
        $this->entityManager()->flush();

        return $order;
    }
}
