<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Every class that implements this is tagged, and so reaches the health endpoint without
 * being registered anywhere.
 */
#[AutoconfigureTag]
interface HealthCheck
{
    public function name(): string;

    /**
     * @throws \Throwable when the dependency cannot be used
     */
    public function check(): void;
}
