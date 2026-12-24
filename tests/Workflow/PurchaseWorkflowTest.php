<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\Infrastructure\Temporal\PurchaseInput;
use App\Infrastructure\Temporal\PurchaseWorkflow;
use App\Infrastructure\Temporal\TemporalPurchaseStarter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Temporal\Api\Enums\V1\EventType;
use Temporal\Api\History\V1\HistoryEvent;
use Temporal\Client\GRPC\ServiceClient;
use Temporal\Client\WorkflowClient;
use Temporal\Client\WorkflowOptions;
use Temporal\Testing\Replay\WorkflowReplayer;
use Temporal\Workflow\WorkflowRunInterface;

/**
 * Runs the real workflow on Temporal's test server, which skips the time between retries.
 */
final class PurchaseWorkflowTest extends TestCase
{
    private static Process $worker;
    private static WorkflowClient $client;

    /** @var non-empty-string */
    private string $orderId;
    /** @var WorkflowRunInterface<mixed> */
    private WorkflowRunInterface $run;

    public static function setUpBeforeClass(): void
    {
        $address = $_SERVER['TEMPORAL_ADDRESS'] ?? null;
        self::assertIsString($address);
        self::assertNotSame('', $address);
        self::$client = WorkflowClient::create(ServiceClient::create($address));
        // Where the replayer finds RoadRunner. Must match .rr.yaml.
        $_ENV['RR_RPC'] = 'tcp://127.0.0.1:6101';
        self::$worker = new Process(
            ['rr', 'serve', '-c', 'tests/Workflow/.rr.yaml'],
            \dirname(__DIR__, 2),
            ['TEMPORAL_ADDRESS' => $address],
            timeout: null,
        );
        self::$worker->start();
        // Without this, a worker that cannot start would look like ten slow tests.
        $output = '';
        $started = self::$worker->waitUntil(static function (string $type, string $data) use (&$output): bool {
            $output .= $data;

            return str_contains($output, 'Started Worker');
        });
        self::assertTrue($started, 'The worker did not start: '.$output);
    }

    public static function tearDownAfterClass(): void
    {
        self::$worker->stop(5);
    }

    protected function setUp(): void
    {
        $this->orderId = 'order-'.bin2hex(random_bytes(6));
    }

    public function testHappyPath(): void
    {
        self::assertSame('completed', $this->purchase());
        self::assertSame(['createOrder', 'reserveKey', 'charge', 'completeOrder'], $this->calls());
    }

    public function testADeclinedCardIsNotRetriedAndEverythingIsUndoneInReverse(): void
    {
        $this->script('charge', ['declined']);

        self::assertSame('cancelled', $this->purchase());
        self::assertSame(
            ['createOrder', 'reserveKey', 'charge', 'refund', 'releaseKey', 'cancelOrder'],
            $this->calls(),
        );
    }

    public function testAProviderTimeoutIsRetriedUntilItWorks(): void
    {
        $this->script('charge', ['timeout', 'timeout']);

        self::assertSame('completed', $this->purchase());
        self::assertSame(
            ['createOrder', 'reserveKey', 'charge', 'charge', 'charge', 'completeOrder'],
            $this->calls(),
        );
    }

    public function testACrashWhileReservingIsRetriedAndNothingIsUndone(): void
    {
        $this->script('reserveKey', ['crash']);

        self::assertSame('completed', $this->purchase());
        self::assertSame(
            ['createOrder', 'reserveKey', 'reserveKey', 'charge', 'completeOrder'],
            $this->calls(),
        );
    }

    public function testAProviderThatNeverAnswersIsGivenUpAfterFiveAttemptsAndRefunded(): void
    {
        $this->script('charge', array_fill(0, 5, 'timeout'));

        self::assertSame('cancelled', $this->purchase());
        self::assertSame(
            ['createOrder', 'reserveKey', ...array_fill(0, 5, 'charge'), 'refund', 'releaseKey', 'cancelOrder'],
            $this->calls(),
        );
    }

    public function testOutOfStockNeverReachesThePayment(): void
    {
        $this->script('reserveKey', ['out of stock']);

        self::assertSame('cancelled', $this->purchase());
        self::assertSame(['createOrder', 'reserveKey', 'releaseKey', 'cancelOrder'], $this->calls());
    }

    public function testAStepIsUndoneEvenIfItNeverReportedSuccess(): void
    {
        $this->script('createOrder', array_fill(0, 5, 'crash'));

        self::assertSame('cancelled', $this->purchase());
        self::assertSame([...array_fill(0, 5, 'createOrder'), 'cancelOrder'], $this->calls());
    }

    public function testCompensationsAreRetriedFarBeyondTheLimitOfNormalSteps(): void
    {
        $this->script('charge', ['declined']);
        $this->script('refund', array_fill(0, 20, 'timeout'));

        self::assertSame('cancelled', $this->purchase());
        self::assertSame(
            ['createOrder', 'reserveKey', 'charge', ...array_fill(0, 21, 'refund'), 'releaseKey', 'cancelOrder'],
            $this->calls(),
        );
    }

    public function testAPaidOrderIsCompletedHoweverLongItTakesAndNeverUndone(): void
    {
        $this->script('completeOrder', array_fill(0, 20, 'crash'));

        self::assertSame('completed', $this->purchase());
        self::assertSame(
            ['createOrder', 'reserveKey', 'charge', ...array_fill(0, 21, 'completeOrder')],
            $this->calls(),
        );
    }

    public function testAnOpenCircuitDecidesHowLongToWaitBeforeTheNextAttempt(): void
    {
        $this->script('charge', ['circuit open']);

        self::assertSame('completed', $this->purchase());

        // The first retry normally comes after 1 second. The server's clock shows the wait.
        $charge = $this->activityTimes('Purchase.charge');
        self::assertEqualsWithDelta(7.5, $charge['started'] - $charge['scheduled'], 1);
    }

    public function testStartingTheSameOrderAgainNeverRunsASecondPurchase(): void
    {
        $starter = new TemporalPurchaseStarter(self::$client);

        $starter->start($this->orderId, 'game-1', 'buyer@example.com');
        $starter->start($this->orderId, 'game-1', 'buyer@example.com');
        self::$client->newUntypedRunningWorkflowStub($this->orderId)->getResult('string', 10);
        $starter->start($this->orderId, 'game-1', 'buyer@example.com');

        self::assertSame(['createOrder', 'reserveKey', 'charge', 'completeOrder'], $this->calls());
    }

    /**
     * Purchases that are running during a deployment continue with the new code. This replays a
     * stored purchase and fails if the new code would take another path than the old one did.
     *
     * After an intended change, protect running purchases with Workflow::getVersion() and
     * record a new file with "temporal workflow show --workflow-id ... --output json".
     */
    public function testTheCurrentCodeCanContinueAPurchaseStartedByOlderCode(): void
    {
        $this->expectNotToPerformAssertions();

        new WorkflowReplayer()->replayFromJSON('Purchase', __DIR__.'/declined-purchase-history.json');
    }

    private function purchase(): string
    {
        $workflow = self::$client->newWorkflowStub(
            PurchaseWorkflow::class,
            WorkflowOptions::new()->withTaskQueue(TemporalPurchaseStarter::TASK_QUEUE)->withWorkflowId($this->orderId),
        );
        $this->run = self::$client->start($workflow, new PurchaseInput($this->orderId, 'game-1', 'buyer@example.com'));
        $result = $this->run->getResult('string', 10);
        self::assertIsString($result);

        return $result;
    }

    /**
     * @param list<string> $outcomes one per attempt; after the last one, the activity succeeds
     */
    private function script(string $activity, array $outcomes): void
    {
        self::redis()->rPush('script:'.$this->orderId.':'.$activity, ...$outcomes);
    }

    /**
     * @return array<mixed>
     */
    private function calls(): array
    {
        return self::redis()->lRange('calls:'.$this->orderId, 0, -1);
    }

    /**
     * @return array{scheduled: float, started: float} in seconds
     */
    private function activityTimes(string $type): array
    {
        $scheduled = null;
        /** @var HistoryEvent $event */
        foreach (self::$client->getWorkflowHistory($this->run->getExecution())->getEvents() as $event) {
            $time = (float) $event->getEventTime()?->toDateTime()->format('U.u');
            if ($type === $event->getActivityTaskScheduledEventAttributes()?->getActivityType()?->getName()) {
                $scheduled = $time;
            } elseif (null !== $scheduled && EventType::EVENT_TYPE_ACTIVITY_TASK_STARTED === $event->getEventType()) {
                return ['scheduled' => $scheduled, 'started' => $time];
            }
        }

        self::fail('The activity did not run.');
    }

    public static function redis(): \Redis
    {
        $redis = new \Redis();
        $redis->connect('redis');
        $redis->select(1);

        return $redis;
    }
}
