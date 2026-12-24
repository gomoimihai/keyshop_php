<?php

declare(strict_types=1);

namespace App\Tests\Failure;

use App\Infrastructure\Temporal\TemporalPurchaseStarter;
use App\Tests\Integration\DatabaseTestCase;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Process\Process;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Temporal\Client\ClientOptions;
use Temporal\Client\GRPC\ServiceClient;
use Temporal\Client\WorkflowClient;

/**
 * Breaks things in the middle of real purchases: the real worker and activities, a real Temporal
 * server, Postgres and Redis, and a private copy of the fake provider.
 *
 * Unlike the workflow tests this uses the normal server, in its own namespace, because time has
 * to be real here: the breaker and the provider do not know about skipped time.
 */
final class FailureTest extends DatabaseTestCase
{
    private const string PROVIDER_URL = 'http://127.0.0.1:8098';
    private const string TEMPORAL_ADDRESS = 'temporal:7233';
    private const string NAMESPACE = 'test';

    private static Process $provider;
    private static string $ledgerFile;
    private static WorkflowClient $client;

    private Process $worker;
    private string $orderId;

    public static function setUpBeforeClass(): void
    {
        self::$ledgerFile = sys_get_temp_dir().'/payments-'.bin2hex(random_bytes(4)).'.sqlite';
        self::$provider = new Process(
            ['php', '-S', '127.0.0.1:8098', 'index.php'],
            \dirname(__DIR__, 2).'/payment-provider',
            ['LEDGER_FILE' => self::$ledgerFile, 'PHP_CLI_SERVER_WORKERS' => '4'],
            timeout: null,
        );
        self::$provider->start();
        self::$provider->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'started'));
        self::$client = WorkflowClient::create(
            ServiceClient::create(self::TEMPORAL_ADDRESS),
            new ClientOptions()->withNamespace(self::NAMESPACE),
        );
    }

    public static function tearDownAfterClass(): void
    {
        self::$provider->stop(1);
        foreach (glob(self::$ledgerFile.'*') ?: [] as $file) {
            unlink($file);
        }
    }

    protected function setUp(): void
    {
        $this->resetDatabase();
        self::getContainer()->get(\Redis::class)->del('circuit:payment');
        $this->provider(['success' => 100]);
        $this->orderId = Uuid::v4()->toString();
        $this->worker = $this->startWorker();
    }

    protected function tearDown(): void
    {
        $this->worker->stop(5);
        parent::tearDown();
    }

    public function testAWorkerKilledAfterTheMoneyMovedLosesNothingAndChargesOnce(): void
    {
        // The provider takes the money at once and answers 2.5 seconds later. Kill in between.
        $this->provider(['slow' => 100], slowMs: 2500);
        $this->buy();
        $this->waitFor(fn (): bool => null !== $this->charge());
        $this->killWorker();

        self::assertSame('reserved', $this->orderStatus(), 'Nobody knows yet that the buyer has paid.');

        $this->worker = $this->startWorker();

        self::assertSame('completed', $this->outcome());
        $this->assertSoldOnce();
        self::assertContains('charge.recognised', $this->events(), 'The second attempt was the same charge.');
    }

    public function testAPurchaseSurvivesAnOutageOfTheProvider(): void
    {
        $this->provider(['error' => 100]);
        $this->buy();
        $this->waitFor(fn (): bool => str_starts_with($this->circuit(), 'open'));
        self::assertSame('reserved', $this->orderStatus());

        $this->provider(['success' => 100]);

        self::assertSame('completed', $this->outcome());
        $this->assertSoldOnce();
        self::assertStringStartsWith('closed', $this->circuit());
    }

    public function testAChargeWhoseAnswerNeverArrivesIsNotTakenTwice(): void
    {
        // Longer than the 3 seconds after which our HTTP client gives up.
        $this->provider(['chargedTimeout' => 100], timeoutMs: 4000);
        $this->buy();

        self::assertSame('completed', $this->outcome());
        $this->assertSoldOnce();
        self::assertContains('step.retrying', $this->events());
        self::assertContains('charge.recognised', $this->events());
    }

    public function testADeclinedCardLeavesNoTrace(): void
    {
        $this->provider(['declined' => 100]);
        $this->buy();

        self::assertSame('cancelled', $this->outcome());
        self::assertSame('cancelled', $this->orderStatus());
        self::assertSame(2, $this->keysInStock());
        self::assertSame('declined', $this->charge()['status'] ?? null, 'No money moved, so the refund had nothing to do.');
    }

    private function buy(): void
    {
        $game = $this->givenGameWithKeys(2);
        new TemporalPurchaseStarter(self::$client)->start($this->orderId, $game->id, 'buyer@example.com');
    }

    private function outcome(): mixed
    {
        \assert('' !== $this->orderId);

        return self::$client->newUntypedRunningWorkflowStub($this->orderId)->getResult('string', 40);
    }

    private function assertSoldOnce(): void
    {
        self::assertSame('completed', $this->orderStatus());
        self::assertSame(1, $this->keysInStock());
        self::assertSame(['status' => 'succeeded', 'amount_cents' => 1999], $this->charge());
    }

    private function startWorker(): Process
    {
        $worker = new Process(
            ['rr', 'serve', '-c', '.rr.yaml'],
            \dirname(__DIR__, 2),
            [
                'APP_ENV' => 'test',
                'TEMPORAL_ADDRESS' => self::TEMPORAL_ADDRESS,
                'TEMPORAL_NAMESPACE' => self::NAMESPACE,
                'PAYMENT_URL' => self::PROVIDER_URL,
            ],
            timeout: null,
        );
        $worker->start();
        $output = '';
        $started = $worker->waitUntil(static function (string $type, string $data) use (&$output): bool {
            $output .= $data;

            return str_contains($output, 'Started Worker');
        });
        self::assertTrue($started, 'The worker did not start: '.$output);

        return $worker;
    }

    /**
     * Like a power cut: no signal handler runs, neither in RoadRunner nor in its PHP processes.
     */
    private function killWorker(): void
    {
        $this->worker->signal(\SIGKILL);
        new Process(['pkill', '-KILL', '-f', 'app:temporal-worker'])->mustRun();
        $this->waitFor(fn (): bool => !$this->worker->isRunning());
    }

    /**
     * @param array<string, int> $rates
     */
    private function provider(array $rates, int $slowMs = 100, int $timeoutMs = 4000): void
    {
        $response = $this->http()->request('PUT', '/config', [
            'json' => ['rates' => $rates, 'slowMs' => $slowMs, 'timeoutMs' => $timeoutMs],
        ]);
        self::assertSame(200, $response->getStatusCode());
    }

    /**
     * What the provider has written down for this order.
     *
     * @return array{status: string, amount_cents: int}|null
     */
    private function charge(): ?array
    {
        $response = $this->http()->request('GET', '/charges/'.$this->orderId);

        /* @phpstan-ignore return.type (decoded JSON) */
        return 404 === $response->getStatusCode() ? null : $response->toArray();
    }

    private function http(): HttpClientInterface
    {
        return HttpClient::createForBaseUri(self::PROVIDER_URL);
    }

    private function orderStatus(): mixed
    {
        return $this->connection()->fetchOne('SELECT status FROM orders WHERE id = ?', [$this->orderId]);
    }

    private function circuit(): string
    {
        $state = self::getContainer()->get(\Redis::class)->get('circuit:payment');

        return \is_string($state) ? $state : '';
    }

    private function keysInStock(): mixed
    {
        return $this->connection()->fetchOne('SELECT COUNT(*) FROM license_keys WHERE order_id IS NULL');
    }

    /**
     * @return list<mixed>
     */
    private function events(): array
    {
        return $this->connection()->fetchFirstColumn('SELECT type FROM process_events WHERE order_id = ?', [$this->orderId]);
    }

    /**
     * @param \Closure(): bool $condition
     */
    private function waitFor(\Closure $condition): void
    {
        $giveUpAt = microtime(true) + 20;
        while (!$condition()) {
            self::assertLessThan($giveUpAt, microtime(true), 'It did not happen within 20 seconds.');
            usleep(50_000);
        }
    }
}
