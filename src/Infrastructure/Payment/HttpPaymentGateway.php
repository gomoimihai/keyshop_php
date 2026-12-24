<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment;

use App\Application\Exception\CardDeclined;
use App\Application\Exception\PaymentRejected;
use App\Application\Exception\PaymentUnavailable;
use App\Application\Port\PaymentGateway;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Makes one attempt per call. Temporal does the retrying: retries here would multiply with its.
 */
final readonly class HttpPaymentGateway implements PaymentGateway
{
    public function __construct(#[Target('payment.client')] private HttpClientInterface $client)
    {
    }

    public function charge(string $orderId, int $amountCents): void
    {
        $this->post('/charges', [
            'headers' => ['Idempotency-Key' => $orderId],
            'json' => ['amountCents' => $amountCents],
        ]);
    }

    public function refund(string $orderId): void
    {
        $this->post('/charges/'.rawurlencode($orderId).'/refund', []);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function post(string $path, array $options): void
    {
        try {
            $status = $this->client->request('POST', $path, $options)->getStatusCode();
        } catch (TransportExceptionInterface $e) {
            throw new PaymentUnavailable('The payment provider did not answer.', previous: $e);
        }

        match (true) {
            $status < 300 => null,
            402 === $status => throw new CardDeclined(),
            // 408 (request timeout) and 429 (too many requests) are temporary, unlike other 4xx.
            $status >= 500, 408 === $status, 429 === $status => throw new PaymentUnavailable(\sprintf('The payment provider answered with status %d.', $status)),
            default => throw PaymentRejected::withStatus($status),
        };
    }
}
