<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Fixtures;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Symfony\Component\Uid\Uuid;
use Temporal\Activity\ActivityOptions;
use Temporal\Common\RetryOptions;
use Temporal\Workflow;
use Temporal\Workflow\WorkflowInterface;

#[WorkflowInterface]
final class BadWorkflow
{
    public function run(): void
    {
        time();
        random_int(1, 6);
        new \DateTimeImmutable();
        new CarbonImmutable();
        CarbonImmutable::now();
        Uuid::v4();
    }

    public function activities(): void
    {
        Workflow::newActivityStub(\stdClass::class);
        Workflow::newActivityStub(\stdClass::class, ActivityOptions::new()->withStartToCloseTimeout(5));
    }
}

#[WorkflowInterface]
final class GoodWorkflow
{
    public function run(): void
    {
        Workflow::now();
        CarbonInterval::seconds(5);
        \count([]);
        Workflow::newActivityStub(
            \stdClass::class,
            ActivityOptions::new()->withStartToCloseTimeout(5)->withRetryOptions(RetryOptions::new()),
        );
    }
}

final class NotAWorkflow
{
    public function run(): void
    {
        time();
        new \DateTimeImmutable();
    }
}
