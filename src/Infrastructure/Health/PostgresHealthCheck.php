<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

use Doctrine\DBAL\Connection;

final readonly class PostgresHealthCheck implements HealthCheck
{
    public function __construct(private Connection $connection)
    {
    }

    public function name(): string
    {
        return 'postgres';
    }

    public function check(): void
    {
        $this->connection->executeQuery('SELECT 1');
    }
}
