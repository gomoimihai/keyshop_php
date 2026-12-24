<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224082040 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create games, orders and license keys';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE games (title VARCHAR(255) NOT NULL, price_cents INT NOT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE license_keys (id UUID NOT NULL, code VARCHAR(255) NOT NULL, order_id UUID DEFAULT NULL, game_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3E6111FF77153098 ON license_keys (code)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3E6111FF8D9F6D38 ON license_keys (order_id)');
        $this->addSql('CREATE INDEX license_keys_in_stock ON license_keys (game_id) WHERE (order_id IS NULL)');
        $this->addSql('CREATE INDEX IDX_3E6111FFE48FD905 ON license_keys (game_id)');
        $this->addSql('CREATE TABLE orders (buyer_email VARCHAR(255) NOT NULL, price_cents INT NOT NULL, status VARCHAR(20) NOT NULL, id UUID NOT NULL, game_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_E52FFDEEE48FD905 ON orders (game_id)');
        $this->addSql('ALTER TABLE license_keys ADD CONSTRAINT FK_3E6111FF8D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id)');
        $this->addSql('ALTER TABLE license_keys ADD CONSTRAINT FK_3E6111FFE48FD905 FOREIGN KEY (game_id) REFERENCES games (id)');
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT FK_E52FFDEEE48FD905 FOREIGN KEY (game_id) REFERENCES games (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE license_keys DROP CONSTRAINT FK_3E6111FF8D9F6D38');
        $this->addSql('ALTER TABLE license_keys DROP CONSTRAINT FK_3E6111FFE48FD905');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT FK_E52FFDEEE48FD905');
        $this->addSql('DROP TABLE games');
        $this->addSql('DROP TABLE license_keys');
        $this->addSql('DROP TABLE orders');
    }
}
