<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218183000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track who paid purchase and delivery on planning goods';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE planning_goods
            ADD purchase_paid_by VARCHAR(16) DEFAULT 'me' NOT NULL,
            ADD delivery_paid_by VARCHAR(16) DEFAULT 'me' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE planning_goods
            DROP purchase_paid_by,
            DROP delivery_paid_by');
    }
}
