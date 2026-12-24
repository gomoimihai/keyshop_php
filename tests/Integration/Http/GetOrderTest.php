<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Application\Bus\CommandBus;
use App\Application\Command\ReserveKey;
use App\Domain\Event\OrderChanged;
use App\Domain\Order;
use App\Tests\Integration\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

final class GetOrderTest extends DatabaseTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->resetDatabase();
    }

    public function testIsAcceptedUntilTheProjectorHasRunAndThenPending(): void
    {
        $game = $this->givenGameWithKeys(1);
        $this->client->jsonRequest(
            'POST',
            '/orders',
            ['gameId' => $game->id, 'buyerEmail' => 'buyer@example.com'],
            ['HTTP_IDEMPOTENCY_KEY' => 'key-1'],
        );
        /** @var array{orderId: string} $placed */
        $placed = json_decode((string) $this->client->getResponse()->getContent(), true);

        self::assertSame('accepted', $this->getOrder($placed['orderId'])['status']);
        $this->runProjector();
        self::assertSame(
            ['id' => $placed['orderId'], 'status' => 'pending', 'gameId' => $game->id, 'priceCents' => 1999, 'key' => null],
            $this->getOrder($placed['orderId']),
        );
    }

    public function testShowsTheKeyOnlyOnceTheOrderIsCompleted(): void
    {
        $order = $this->givenPendingOrder($this->givenGameWithKeys(1));
        self::getContainer()->get(CommandBus::class)->execute(new ReserveKey($order->id));
        $this->runProjector();

        self::assertSame('reserved', $this->getOrder($order->id)['status']);
        self::assertStringNotContainsString('CODE-', (string) $this->client->getResponse()->getContent());

        $order = $this->entityManager()->find(Order::class, $order->id);
        self::assertNotNull($order);
        $order->complete();
        $this->entityManager()->flush();
        $this->eventBus()->dispatch(new OrderChanged($order->id));
        $this->runProjector();

        $completed = $this->getOrder($order->id);
        self::assertSame('completed', $completed['status']);
        self::assertStringStartsWith('CODE-', (string) $completed['key']);
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
    }

    public function testUnknownOrderIsNotFound(): void
    {
        $this->client->request('GET', '/orders/'.Uuid::v4()->toString());

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return array{id: string, status: string, gameId: ?string, priceCents: ?int, key: ?string}
     */
    private function getOrder(string $id): array
    {
        $this->client->request('GET', '/orders/'.$id);
        self::assertResponseIsSuccessful();

        /* @phpstan-ignore return.type (decoded JSON) */
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }
}
