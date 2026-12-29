<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224090127 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename user entities to company entities while preserving membership references';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_entities RENAME INDEX UNIQ_B06180E577153098 TO UNIQ_487B718877153098, RENAME TO company_entities');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE company_entities RENAME INDEX UNIQ_487B718877153098 TO UNIQ_B06180E577153098, RENAME TO user_entities');
    }
}
