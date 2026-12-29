<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224043000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep existing user role assignments active and allow individual deactivation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_role_assignments ADD active TINYINT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            (bool) $this->connection->fetchOne('SELECT 1 FROM user_role_assignments WHERE active = 0 LIMIT 1'),
            'Resolve inactive assignments before rolling back to prevent unintended access.'
        );
        $this->addSql('ALTER TABLE user_role_assignments DROP active');
    }
}
