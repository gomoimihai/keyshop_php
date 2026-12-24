<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Exception\CardDeclined;
use App\Application\Exception\PaymentRejected;
use App\Application\Exception\PaymentUnavailable;
use App\Application\Port\PaymentGateway;
use App\Infrastructure\CircuitBreaker\CircuitBreaker;
use App\Infrastructure\CircuitBreaker\CircuitSettings;
use App\Infrastructure\Payment\CircuitBreakerPaymentGateway;
use App\Infrastructure\Payment\HttpPaymentGateway;
use App\Tests\Unit\Infrastructure\CircuitBreaker\InMemoryCircuitStorage;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Talks to a private copy of the real fake provider, over HTTP.
 */
final class PaymentGatewayTest extends TestCase
{
    private const string URL = 'http://127.0.0.1:8099';
    private const array DOWN = ['error' => 100];

    private static Process $provider;
    private static string $ledgerFile;

    public static function setUpBeforeClass(): void
    {
        self::$ledgerFile = sys_get_temp_dir().'/payments-'.bin2hex(random_bytes(4)).'.sqlite';
        self::$provider = new Process(
            ['php', '-S', '127.0.0.1:8099', 'index.php'],
            \dirname(__DIR__, 2).'/payment-provider',
            ['LEDGER_FILE' => self::$ledgerFile, 'PHP_CLI_SERVER_WORKERS' => '4'],
        );
        self::$provider->start();
        self::$provider->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'started'));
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
        $this->providerRates(['success' => 100]);
    }

    public function testChargingTwiceWithTheSameOrderIdTakesTheMoneyOnce(): void
    {
        $orderId = $this->newOrderId();

        self::assertFalse($this->gateway()->charge($orderId, 1999));
        self::assertTrue($this->gateway()->charge($orderId, 1999), 'The provider says that it knew this charge.');

        self::assertSame(['status' => 'succeeded', 'amount_cents' => 1999], $this->chargeAtProvider($orderId));
    }

    public function testADeclinedCardIsAFinalAnswer(): void
    {
        $this->providerRates(['declined' => 100]);

        $this->expectException(CardDeclined::class);
        $this->gateway()->charge($this->newOrderId(), 1999);
    }

    public function testAServerErrorIsUnavailable(): void
    {
        $this->providerRates(self::DOWN);

        $this->expectException(PaymentUnavailable::class);
        $this->gateway()->charge($this->newOrderId(), 1999);
    }

    public function testASlowAnswerWithinTheTimeLimitIsASuccess(): void
    {
        $this->providerRates(['slow' => 100]);
        $orderId = $this->newOrderId();

        $this->gateway()->charge($orderId, 1999);

        self::assertSame('succeeded', $this->chargeAtProvider($orderId)['status'] ?? null);
    }

    public function testAChargeWhoseAnswerGotLostSucceedsOnRetryWithoutASecondCharge(): void
    {
        $this->providerRates(['chargedTimeout' => 100]);
        $orderId = $this->newOrderId();

        try {
            $this->gateway()->charge($orderId, 1999);
            self::fail('The first answer must time out.');
        } catch (PaymentUnavailable) {
        }
        self::assertSame('succeeded', $this->chargeAtProvider($orderId)['status'] ?? null, 'The money has moved, but we do not know it.');

        self::assertTrue($this->gateway()->charge($orderId, 1999));
    }

    public function testRefundingTwiceIsHarmless(): void
    {
        $orderId = $this->newOrderId();
        $this->gateway()->charge($orderId, 1999);

        $this->gateway()->refund($orderId);
        $this->gateway()->refund($orderId);

        self::assertSame('refunded', $this->chargeAtProvider($orderId)['status'] ?? null);
    }

    public function testAChargeThatArrivesAfterItsRefundIsRefused(): void
    {
        $orderId = $this->newOrderId();
        $this->gateway()->refund($orderId);

        try {
            $this->gateway()->charge($orderId, 1999);
            self::fail('The late charge must be refused.');
        } catch (PaymentRejected) {
        }

        self::assertSame(['status' => 'voided', 'amount_cents' => 0], $this->chargeAtProvider($orderId));
    }

    public function testAnOpenCircuitDoesNotCallTheProviderAndSaysWhenToRetry(): void
    {
        $gateway = $this->withCircuitBreaker($this->gateway());
        $this->providerRates(self::DOWN);
        for ($i = 0; $i < 3; ++$i) {
            try {
                $gateway->charge($this->newOrderId(), 1999);
                self::fail('The provider is down.');
            } catch (PaymentUnavailable $e) {
                self::assertNull($e->retryAfterMs, 'The provider itself answered.');
            }
        }

        // Healthy again, so a charge that reached the provider would be recorded.
        $this->providerRates(['success' => 100]);
        $orderId = $this->newOrderId();
        try {
            $gateway->charge($orderId, 1999);
            self::fail('The circuit must be open.');
        } catch (PaymentUnavailable $e) {
            self::assertEqualsWithDelta(10_000, $e->retryAfterMs, 1000);
        }

        self::assertNull($this->chargeAtProvider($orderId));
    }

    #[TestWith([['success' => 50]])]
    #[TestWith([['success' => 150, 'declined' => -50]])]
    #[TestWith([['typo' => 100]])]
    public function testTheProviderRefusesRatesThatMakeNoSense(mixed $rates): void
    {
        self::assertSame(400, $this->http()->request('PUT', '/config', ['json' => ['rates' => $rates]])->getStatusCode());
    }

    private function gateway(): PaymentGateway
    {
        // Shorter limits than in production, to keep the tests fast.
        return new HttpPaymentGateway(HttpClient::createForBaseUri(self::URL, ['timeout' => 0.4, 'max_duration' => 0.4]));
    }

    private function withCircuitBreaker(PaymentGateway $gateway): PaymentGateway
    {
        return new CircuitBreakerPaymentGateway($gateway, new CircuitBreaker(
            'payment',
            new CircuitSettings(),
            new InMemoryCircuitStorage(),
            new NativeClock(),
            new NullLogger(),
        ));
    }

    /**
     * @param array<string, int> $rates
     */
    private function providerRates(array $rates): void
    {
        $response = $this->http()->request('PUT', '/config', ['json' => ['rates' => $rates, 'slowMs' => 100, 'timeoutMs' => 800]]);
        self::assertSame(200, $response->getStatusCode());
    }

    /**
     * @return array{status: string, amount_cents: int}|null
     */
    private function chargeAtProvider(string $orderId): ?array
    {
        $response = $this->http()->request('GET', '/charges/'.$orderId);
        if (404 === $response->getStatusCode()) {
            return null;
        }

        /* @phpstan-ignore return.type (decoded JSON) */
        return $response->toArray();
    }

    private function http(): HttpClientInterface
    {
        return HttpClient::createForBaseUri(self::URL);
    }

    private function newOrderId(): string
    {
        return bin2hex(random_bytes(8));
    }
}
