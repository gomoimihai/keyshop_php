<?php

declare(strict_types=1);

namespace App\Infrastructure\Temporal;

use Carbon\CarbonInterval;
use Temporal\Client\GRPC\Context;
use Temporal\Client\GRPC\ServiceClient;
use Temporal\Client\WorkflowClient;
use Temporal\Client\WorkflowClientInterface;
use Temporal\Common\RetryOptions;

final readonly class WorkflowClientFactory
{
    /**
     * With limits, because an HTTP request is waiting. The client retries with the same
     * Idempotency-Key, so giving up early is safe.
     *
     * @param non-empty-string $address
     */
    public static function create(string $address): WorkflowClientInterface
    {
        return WorkflowClient::create(ServiceClient::create($address)->withContext(
            Context::default()
                ->withTimeout(CarbonInterval::seconds(3))
                ->withRetryOptions(RetryOptions::new()->withMaximumAttempts(2)),
        ));
    }
}
