<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Domain\Event\StockChanged;
use App\Infrastructure\Metrics\PurchaseMetrics;
use App\Infrastructure\ProcessEvents\ProcessEvent;
use App\Infrastructure\ProcessEvents\ProcessEvents;
use App\Infrastructure\ProcessEvents\ProcessEventType;
use App\Tests\Integration\DatabaseTestCase;
use Prometheus\Storage\Redis as RedisStorage;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

final class MetricsTest extends DatabaseTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->resetDatabase();
        $redis = self::getContainer()->get(\Redis::class);
        $redis->del('circuit:payment');
        RedisStorage::fromExistingConnection($redis)->wipeStorage();
    }

    public function testCountsAPurchaseOnceEvenIfItsEndIsReportedTwice(): void
    {
        $orderId = Uuid::v4()->toString();
        $events = self::getContainer()->get(ProcessEvents::class);

        $events->report(ProcessEvent::ofPurchase(ProcessEventType::RequestAccepted, $orderId));
        $events->report(ProcessEvent::ofPurchase(ProcessEventType::StepRetrying, $orderId, 'charge', 1, 5, 'provider_unavailable', 3000));
        $events->report(ProcessEvent::ofPurchase(ProcessEventType::StepSucceeded, $orderId, 'charge', 2, 5, durationMs: 40));
        $events->report(ProcessEvent::ofPurchase(ProcessEventType::WorkflowCompleted, $orderId));
        $events->report(ProcessEvent::ofPurchase(ProcessEventType::WorkflowCompleted, $orderId));

        $metrics = $this->metrics();
        foreach ([
            'keyshop_purchases_accepted_total 1',
            'keyshop_purchases_finished_total{result="completed"} 1',
            'keyshop_step_failures_total{step="charge",reason="provider_unavailable"} 1',
            'keyshop_step_duration_seconds_count{step="charge",result="retrying"} 1',
            'keyshop_step_duration_seconds_sum{step="charge",result="succeeded"} 0.04',
        ] as $line) {
            self::assertStringContainsString($line."\n", $metrics);
        }
        self::assertStringNotContainsString($orderId, $metrics, 'An order id would create a new time series for each order.');
    }

    public function testShowsTheBreakerAndTheWaitingMessages(): void
    {
        $this->eventBus()->dispatch(new StockChanged($this->givenGameWithKeys(1)->id));
        $this->connection()->executeStatement("UPDATE messenger_messages SET created_at = created_at - INTERVAL '90 seconds'");

        $metrics = $this->metrics();

        self::assertStringContainsString("keyshop_circuit_state{circuit=\"payment\",state=\"closed\"} 1\n", $metrics);
        self::assertStringContainsString("keyshop_circuit_state{circuit=\"payment\",state=\"open\"} 0\n", $metrics);
        self::assertStringContainsString("keyshop_outbox_messages{queue=\"events\"} 1\n", $metrics);
        self::assertStringContainsString("keyshop_outbox_messages{queue=\"failed\"} 0\n", $metrics);
        self::assertMatchesRegularExpression('/keyshop_outbox_oldest_message_age_seconds\{queue="events"\} 9\d\n/', $metrics);
    }

    public function testABrokenRedisThrowsNothing(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        new PurchaseMetrics(new \Redis(), $logger)
            ->record(ProcessEvent::ofPurchase(ProcessEventType::WorkflowCompleted, Uuid::v4()->toString()));
    }

    private function metrics(): string
    {
        $this->client->request('GET', '/metrics');
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }
}
