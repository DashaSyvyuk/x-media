<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add notes and supplier earnings to planning goods';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE planning_goods
            ADD notes LONGTEXT DEFAULT NULL,
            ADD supplier_earnings NUMERIC(12, 2) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE planning_goods
            DROP notes,
            DROP supplier_earnings');
    }
}
