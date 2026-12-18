<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'CRM projects with credentials and payment history';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE crm_projects (
            id INT UNSIGNED AUTO_INCREMENT NOT NULL,
            title VARCHAR(255) NOT NULL,
            client_name VARCHAR(255) DEFAULT NULL,
            url VARCHAR(500) DEFAULT NULL,
            notes LONGTEXT DEFAULT NULL,
            hosted_until DATE DEFAULT NULL,
            subscription_amount NUMERIC(12, 2) DEFAULT 0 NOT NULL,
            development_price NUMERIC(12, 2) DEFAULT 0 NOT NULL,
            is_active TINYINT(1) DEFAULT 1 NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('CREATE TABLE crm_project_credentials (
            id INT UNSIGNED AUTO_INCREMENT NOT NULL,
            project_id INT UNSIGNED NOT NULL,
            title VARCHAR(255) NOT NULL,
            login VARCHAR(255) DEFAULT NULL,
            secret LONGTEXT DEFAULT NULL,
            url VARCHAR(500) DEFAULT NULL,
            notes LONGTEXT DEFAULT NULL,
            position INT UNSIGNED DEFAULT 0 NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX IDX_CRM_PROJECT_CRED_PROJECT (project_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_CRM_PROJECT_CRED_PROJECT FOREIGN KEY (project_id)
                REFERENCES crm_projects (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('CREATE TABLE crm_project_payments (
            id INT UNSIGNED AUTO_INCREMENT NOT NULL,
            project_id INT UNSIGNED NOT NULL,
            kind VARCHAR(32) NOT NULL,
            amount NUMERIC(12, 2) NOT NULL,
            paid_at DATE NOT NULL,
            note LONGTEXT DEFAULT NULL,
            covers_until DATE DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX IDX_CRM_PROJECT_PAY_PROJECT (project_id),
            INDEX IDX_CRM_PROJECT_PAY_KIND (kind),
            PRIMARY KEY(id),
            CONSTRAINT FK_CRM_PROJECT_PAY_PROJECT FOREIGN KEY (project_id)
                REFERENCES crm_projects (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_project_credentials DROP FOREIGN KEY FK_CRM_PROJECT_CRED_PROJECT');
        $this->addSql('ALTER TABLE crm_project_payments DROP FOREIGN KEY FK_CRM_PROJECT_PAY_PROJECT');
        $this->addSql('DROP TABLE crm_project_credentials');
        $this->addSql('DROP TABLE crm_project_payments');
        $this->addSql('DROP TABLE crm_projects');
    }
}
