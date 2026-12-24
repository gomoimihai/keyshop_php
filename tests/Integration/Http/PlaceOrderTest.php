<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

final class PlaceOrderTest extends DatabaseTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->resetDatabase();
    }

    public function testRepeatingARequestReturnsTheSameOrderAndCreatesOnlyOne(): void
    {
        $game = $this->givenGameWithKeys(2);

        $first = $this->placeOrder($game->id, 'key-1');
        $second = $this->placeOrder($game->id, 'key-1');

        self::assertSame($first, $second);
        self::assertSame(1, $this->countOrders());
    }

    public function testDifferentKeysCreateDifferentOrders(): void
    {
        $game = $this->givenGameWithKeys(2);

        self::assertNotSame($this->placeOrder($game->id, 'key-1'), $this->placeOrder($game->id, 'key-2'));
        self::assertSame(2, $this->countOrders());
    }

    public function testReusingAKeyForADifferentRequestIsRejected(): void
    {
        $game = $this->givenGameWithKeys(2);
        $this->placeOrder($game->id, 'key-1');

        $this->post(['gameId' => $game->id, 'buyerEmail' => 'someone-else@example.com'], 'key-1');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->countOrders());
    }

    public function testRejectsAnIdempotencyKeyThatIsTooLong(): void
    {
        $game = $this->givenGameWithKeys(1);

        $this->post(['gameId' => $game->id, 'buyerEmail' => 'buyer@example.com'], str_repeat('x', 256));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->countOrders());
    }

    public function testRequiresAnIdempotencyKey(): void
    {
        $this->post(['gameId' => Uuid::v7()->toString(), 'buyerEmail' => 'buyer@example.com'], null);

        self::assertResponseStatusCodeSame(400);
    }

    public function testRejectsAnUnknownGameWithoutUsingUpTheKey(): void
    {
        $this->post(['gameId' => Uuid::v7()->toString(), 'buyerEmail' => 'buyer@example.com'], 'key-1');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM order_requests'));
    }

    #[TestWith(['not-a-uuid', 'buyer@example.com'])]
    #[TestWith(['01a2a723-5807-75bd-86c9-733c122b9e17', 'not-an-email'])]
    public function testRejectsAnInvalidBody(string $gameId, string $buyerEmail): void
    {
        $this->post(['gameId' => $gameId, 'buyerEmail' => $buyerEmail], 'key-1');

        self::assertResponseStatusCodeSame(422);
    }

    private function placeOrder(string $gameId, string $idempotencyKey): string
    {
        $this->post(['gameId' => $gameId, 'buyerEmail' => 'buyer@example.com'], $idempotencyKey);

        self::assertResponseStatusCodeSame(202);
        /** @var array{orderId: string} $body */
        $body = json_decode((string) $this->client->getResponse()->getContent(), true);

        return $body['orderId'];
    }

    /**
     * @param array<string, string> $body
     */
    private function post(array $body, ?string $idempotencyKey): void
    {
        $this->client->jsonRequest(
            'POST',
            '/orders',
            $body,
            null === $idempotencyKey ? [] : ['HTTP_IDEMPOTENCY_KEY' => $idempotencyKey],
        );
    }

    private function countOrders(): mixed
    {
        return $this->connection()->fetchOne('SELECT COUNT(*) FROM orders');
    }
}
