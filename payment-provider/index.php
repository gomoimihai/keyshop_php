<?php

declare(strict_types=1);

/*
 * A fake payment provider. It is a separate system: it shares no code or data with keyshop.
 *
 *   POST /charges                {"amountCents": 1999}, header Idempotency-Key
 *   GET  /charges/{key}
 *   POST /charges/{key}/refund
 *   GET  /config, PUT /config    {"rates": {"success": 80, "declined": 20}}
 */

namespace PaymentProvider;

require __DIR__.'/Config.php';
require __DIR__.'/Ledger.php';

/**
 * @param array<string, mixed>|Config $body
 */
function respond(int $status, array|Config $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body, \JSON_THROW_ON_ERROR);
    exit;
}

$ledger = new Ledger(getenv('LEDGER_FILE') ?: '/tmp/payments.sqlite');
$config = $ledger->config();

$method = $_SERVER['REQUEST_METHOD'] ?? '';
$uri = $_SERVER['REQUEST_URI'] ?? '';
$path = \is_string($uri) ? (string) parse_url($uri, \PHP_URL_PATH) : '';
$body = (string) file_get_contents('php://input');

if ('GET' === $method && '/health' === $path) {
    respond(200, ['status' => 'up']);
}

if ('/config' === $path) {
    if ('PUT' === $method) {
        try {
            $config = Config::fromJson($body);
        } catch (\InvalidArgumentException $e) {
            respond(400, ['error' => $e->getMessage()]);
        }
        $ledger->saveConfig($config);
    }
    respond(200, $config);
}

if ('GET' === $method && 1 === preg_match('#^/charges/([^/]+)$#', $path, $match)) {
    $charge = $ledger->find($match[1]);
    respond(null === $charge ? 404 : 200, $charge ?? ['error' => 'not_found']);
}

$outcome = $config->pickOutcome();

if ('POST' === $method && 1 === preg_match('#^/charges/([^/]+)/refund$#', $path, $match)) {
    if ('error' === $outcome) {
        respond(500, ['error' => 'internal_error']);
    }
    respond(200, $ledger->refund($match[1]));
}

if ('POST' !== $method || '/charges' !== $path) {
    respond(404, ['error' => 'not_found']);
}

$key = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
$request = json_decode($body, true);
$amountCents = \is_array($request) ? $request['amountCents'] ?? null : null;
if (!\is_string($key) || '' === $key || !\is_int($amountCents) || $amountCents <= 0) {
    respond(400, ['error' => 'invalid_request']);
}

// An outage hits every request, even repeated ones. Nothing is recorded.
if ('error' === $outcome) {
    respond(500, ['error' => 'internal_error']);
}

// A repeated key gets the recorded answer at once, whatever the current rates are.
$isRepeat = null !== $ledger->find($key);
$charge = $ledger->record($key, 'declined' === $outcome ? 'declined' : 'succeeded', $amountCents);

if ($isRepeat) {
    // Tells the caller that nothing was charged this time. Stripe uses the same header.
    header('Idempotent-Replayed: true');
} else {
    // The money has already moved. Only the answer is late.
    usleep(1000 * match ($outcome) {
        'slow' => $config->slowMs,
        'chargedTimeout' => $config->timeoutMs,
        default => 0,
    });
}

match (true) {
    \in_array($charge['status'], ['refunded', 'voided'], true) => respond(409, ['error' => 'charge_'.$charge['status']]),
    $charge['amount_cents'] !== $amountCents => respond(422, ['error' => 'idempotency_key_reused']),
    'declined' === $charge['status'] => respond(402, ['error' => 'card_declined']),
    default => respond(201, $charge),
};
