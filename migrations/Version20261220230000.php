<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add card background color to CRM projects';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE crm_projects ADD card_color VARCHAR(7) DEFAULT '#ffffff' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_projects DROP card_color');
    }
}
