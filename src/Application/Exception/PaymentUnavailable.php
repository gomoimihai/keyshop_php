<?php

declare(strict_types=1);

namespace App\Application\Exception;

/**
 * No usable answer. The money may or may not have moved, so the only safe next step is to
 * repeat the request with the same idempotency key.
 */
final class PaymentUnavailable extends \RuntimeException
{
    /**
     * @param int|null $retryAfterMs set when trying again sooner is certain to fail
     */
    public function __construct(string $message, public readonly ?int $retryAfterMs = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
