<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Bus\CommandBus;
use App\Application\Command\PlaceOrder;
use App\Application\Command\ReserveKey;
use App\Application\Port\PaymentGateway;
use App\Application\Port\PurchaseStarter;
use App\Infrastructure\Metrics\PurchaseMetrics;
use App\Infrastructure\ProcessEvents\ProcessEvent;
use App\Infrastructure\ProcessEvents\ProcessEvents;
use App\Infrastructure\ProcessEvents\ProcessEventStore;
use App\Infrastructure\ProcessEvents\ProcessEventType;
use App\Infrastructure\ProcessEvents\ReportAcceptedRequests;
use App\Infrastructure\ProcessEvents\ReportRepeatedCharges;
use Doctrine\DBAL\DriverManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Uid\Uuid;

final class ProcessEventsTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        $this->resetDatabase();
    }

    public function testReportingTheSameThingTwiceStoresAndPublishesItOnce(): void
    {
        $hub = $this->createMock(HubInterface::class);
        $hub->expects(self::once())->method('publish');
        $events = new ProcessEvents($this->store(), $hub, $this->metrics(), self::createStub(LoggerInterface::class));
        $orderId = Uuid::v4()->toString();

        $events->report(ProcessEvent::ofPurchase(ProcessEventType::StepStarted, $orderId, 'charge', 1));
        $events->report(ProcessEvent::ofPurchase(ProcessEventType::StepStarted, $orderId, 'charge', 1));

        self::assertCount(1, $this->store()->ofOrder($orderId));
    }

    public function testABrokenHubDoesNotLoseTheEventAndThrowsNothing(): void
    {
        $hub = self::createStub(HubInterface::class);
        $hub->method('publish')->willThrowException(new \RuntimeException('The hub is down.'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $orderId = Uuid::v4()->toString();

        new ProcessEvents($this->store(), $hub, $this->metrics(), $logger)
            ->report(ProcessEvent::ofPurchase(ProcessEventType::WorkflowStarted, $orderId));

        self::assertCount(1, $this->store()->ofOrder($orderId));
    }

    public function testABrokenStoreThrowsNothing(): void
    {
        $noDatabase = DriverManager::getConnection(['driver' => 'pdo_pgsql', 'host' => '127.0.0.1', 'port' => 9]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        new ProcessEvents(new ProcessEventStore($noDatabase), self::createStub(HubInterface::class), $this->metrics(), $logger)
            ->report(ProcessEvent::workerChanged('online'));
    }

    public function testNoEventContainsTheKey(): void
    {
        $order = $this->givenPendingOrder($this->givenGameWithKeys(1));
        self::getContainer()->get(CommandBus::class)->execute(new ReserveKey($order->id));
        $this->runProjector();

        $events = json_encode($this->store()->ofOrder($order->id), \JSON_THROW_ON_ERROR);

        foreach (['key.locked', 'outbox.delivered', 'read_model.updated'] as $type) {
            self::assertStringContainsString($type, $events);
        }
        self::assertStringNotContainsString('CODE-', $events);
    }

    public function testARepeatedRequestIsReportedOnTheFirstOrder(): void
    {
        $command = new PlaceOrder('key-1', $this->givenGameWithKeys(1)->id, 'buyer@example.com');
        $commandBus = self::getContainer()->get(CommandBus::class);

        $orderId = $commandBus->execute($command);
        self::assertNotContains('request.repeated', $this->types($orderId));

        $commandBus->execute($command);
        self::assertContains('request.repeated', $this->types($orderId));
    }

    public function testAPurchaseIsReportedAsAcceptedOnlyIfTemporalTookIt(): void
    {
        $orderId = Uuid::v4()->toString();
        $temporal = self::createStub(PurchaseStarter::class);
        $temporal->method('start')->willReturnOnConsecutiveCalls(self::throwException(new \RuntimeException('Down.')), null);
        $starter = new ReportAcceptedRequests($temporal, self::getContainer()->get(ProcessEvents::class));

        try {
            $starter->start($orderId, 'game-1', 'buyer@example.com');
            self::fail('The caller must see the error.');
        } catch (\RuntimeException) {
        }
        self::assertSame([], $this->types($orderId));

        $starter->start($orderId, 'game-1', 'buyer@example.com');
        self::assertSame(['request.accepted'], $this->types($orderId));
    }

    public function testOnlyARecognisedChargeIsReported(): void
    {
        $orderId = Uuid::v4()->toString();
        $provider = self::createStub(PaymentGateway::class);
        $provider->method('charge')->willReturn(false, true);
        $payments = new ReportRepeatedCharges($provider, self::getContainer()->get(ProcessEvents::class));

        $payments->charge($orderId, 1999);
        self::assertSame([], $this->types($orderId));

        $payments->charge($orderId, 1999);
        self::assertSame(['charge.recognised'], $this->types($orderId));
    }

    /**
     * @return list<string>
     */
    private function types(string $orderId): array
    {
        return array_column($this->store()->ofOrder($orderId), 'type');
    }

    private function metrics(): PurchaseMetrics
    {
        return self::getContainer()->get(PurchaseMetrics::class);
    }

    private function store(): ProcessEventStore
    {
        return self::getContainer()->get(ProcessEventStore::class);
    }
}
