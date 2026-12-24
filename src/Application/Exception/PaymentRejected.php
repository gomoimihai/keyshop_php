<?php

declare(strict_types=1);

namespace App\Application\Exception;

/**
 * The provider refuses the request itself, for example a charge that arrives after its refund.
 * Trying again cannot change it.
 */
final class PaymentRejected extends \RuntimeException
{
    public static function withStatus(int $status): self
    {
        return new self(\sprintf('The payment provider rejected the request with status %d.', $status));
    }
}
