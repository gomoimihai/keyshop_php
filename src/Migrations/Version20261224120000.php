<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the events for the visualizer';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE process_events (
                id UUID PRIMARY KEY,
                order_id UUID,
                sequence INT NOT NULL,
                type VARCHAR(40) NOT NULL,
                step VARCHAR(40),
                attempt INT,
                max_attempts INT,
                status VARCHAR(40),
                duration_ms INT,
                next_attempt_at TIMESTAMPTZ,
                occurred_at TIMESTAMPTZ NOT NULL,
                -- Events of the breaker and the worker have no order, and share one sequence.
                UNIQUE NULLS NOT DISTINCT (order_id, sequence)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE process_events');
    }
}
