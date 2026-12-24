<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Application\Bus\CommandBus;
use App\Application\Command\CompleteOrder;
use App\Application\Command\ReserveKey;
use App\Domain\Event\StockChanged;
use App\Tests\Integration\DatabaseTestCase;
use GraphQL\Type\Introspection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

final class GraphQlTest extends DatabaseTestCase
{
    private const string ORDER = 'query ($id: ID!) { order(id: $id) { status key game { title availableStock } } }';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->resetDatabase();
    }

    public function testListsGames(): void
    {
        $this->eventBus()->dispatch(new StockChanged($this->givenGameWithKeys(3)->id));
        $this->runProjector();

        self::assertSame(
            ['data' => ['games' => [['title' => 'Neon Drift', 'priceCents' => 1999, 'availableStock' => 3]]]],
            $this->ask('{ games { title priceCents availableStock } }'),
        );
    }

    public function testShowsTheKeyOnlyOnceTheOrderIsCompleted(): void
    {
        $orderId = $this->givenPendingOrder($this->givenGameWithKeys(2))->id;
        $commandBus = self::getContainer()->get(CommandBus::class);

        $commandBus->execute(new ReserveKey($orderId));
        $this->runProjector();
        self::assertSame(
            ['data' => ['order' => ['status' => 'RESERVED', 'key' => null, 'game' => ['title' => 'Neon Drift', 'availableStock' => 1]]]],
            $this->ask(self::ORDER, ['id' => $orderId]),
        );

        $commandBus->execute(new CompleteOrder($orderId));
        $this->runProjector();
        $answer = json_encode($this->ask(self::ORDER, ['id' => $orderId]), \JSON_THROW_ON_ERROR);
        self::assertStringContainsString('"status":"COMPLETED","key":"CODE-', $answer);
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
    }

    public function testAnUnknownOrderIsNull(): void
    {
        foreach ([Uuid::v4()->toString(), 'not-a-uuid'] as $id) {
            self::assertSame(['data' => ['order' => null]], $this->ask(self::ORDER, ['id' => $id]));
        }
    }

    public function testAQueryThatAsksForTooMuchIsRefused(): void
    {
        $orders = '';
        for ($i = 0; $i < 201; ++$i) {
            $orders .= \sprintf('o%d: order(id: "x") { id } ', $i);
        }

        $answer = $this->ask('{ '.$orders.'}');

        self::assertArrayNotHasKey('data', $answer);
        self::assertStringContainsString('complexity', json_encode($answer, \JSON_THROW_ON_ERROR));
    }

    public function testToolsCanReadTheSchema(): void
    {
        self::assertArrayNotHasKey('errors', $this->ask(Introspection::getIntrospectionQuery()));
    }

    public function testAnInternalErrorIsNotShownToTheClient(): void
    {
        $this->connection()->executeStatement('ALTER TABLE game_view RENAME TO game_view_gone');

        try {
            $answer = json_encode($this->ask('{ games { title } }'), \JSON_THROW_ON_ERROR);
        } finally {
            $this->connection()->executeStatement('ALTER TABLE game_view_gone RENAME TO game_view');
        }

        self::assertStringContainsString('Internal server error', $answer);
        self::assertStringNotContainsString('game_view', $answer);
    }

    /**
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed>
     */
    private function ask(string $query, array $variables = []): array
    {
        $this->client->jsonRequest('POST', '/graphql', ['query' => $query, 'variables' => $variables]);
        self::assertResponseIsSuccessful();

        /* @phpstan-ignore return.type (decoded JSON) */
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }
}
