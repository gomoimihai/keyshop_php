<?php

declare(strict_types=1);

namespace App\Application\Exception;

final class IdempotencyKeyReused extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('This Idempotency-Key was already used with a different request body.');
    }
}
