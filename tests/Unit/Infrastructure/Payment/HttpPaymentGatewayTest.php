<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Payment;

use App\Application\Exception\CardDeclined;
use App\Application\Exception\PaymentRejected;
use App\Application\Exception\PaymentUnavailable;
use App\Infrastructure\Payment\HttpPaymentGateway;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class HttpPaymentGatewayTest extends TestCase
{
    /**
     * @param class-string<\Throwable> $expected
     */
    #[TestWith([402, CardDeclined::class])]
    #[TestWith([400, PaymentRejected::class])]
    #[TestWith([409, PaymentRejected::class])]
    #[TestWith([408, PaymentUnavailable::class])]
    #[TestWith([429, PaymentUnavailable::class])]
    #[TestWith([503, PaymentUnavailable::class])]
    public function testTranslatesTheStatusIntoWhatTheCallerShouldDo(int $status, string $expected): void
    {
        $client = new MockHttpClient(new MockResponse('', ['http_code' => $status]), 'http://payment');

        $this->expectException($expected);
        new HttpPaymentGateway($client)->charge('order-1', 1999);
    }
}
