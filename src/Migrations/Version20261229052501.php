<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229052501 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store profile definitions, per-record JSON and unique company NPWP';
    }

    public function up(Schema $schema): void
    {
        $companies = $schema->getTable('company_entities');
        if ($companies->hasColumn('npwp')) {
            $this->abortIf((bool) $this->connection->fetchOne(<<<'SQL'
                SELECT 1 FROM (
                    SELECT REPLACE(REPLACE(REPLACE(npwp, ' ', ''), '.', ''), '-', '') AS digits
                    FROM company_entities WHERE npwp IS NOT NULL AND TRIM(npwp) <> ''
                ) legacy
                GROUP BY BINARY digits
                HAVING COUNT(*) > 1 OR MIN(digits REGEXP '^[0-9]+$') = 0 OR MAX(LENGTH(digits)) > 255
                LIMIT 1
                SQL), 'Resolve invalid or duplicate legacy NPWP before migrating.');
            $this->abortIf(true, 'Existing NPWP column requires a reviewed data migration.');
        }
        $this->abortIf($companies->hasColumn('profile_data') || $schema->getTable('users')->hasColumn('profile_data'),
            'Review existing profile data and migrate legacy NPWP separately.');

        $this->addSql('CREATE TABLE profile_fields (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, type VARCHAR(64) NOT NULL, widget VARCHAR(64) NOT NULL, formatter VARCHAR(64) NOT NULL, label JSON NOT NULL, help JSON NOT NULL, owner_access VARCHAR(6) NOT NULL, required TINYINT NOT NULL, position INT NOT NULL, active TINYINT NOT NULL, settings JSON NOT NULL, profile_set_id INT NOT NULL, UNIQUE INDEX uniq_profile_field_code (profile_set_id, code), INDEX IDX_16CF84EF78D16A7F (profile_set_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE profile_sets (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, target VARCHAR(64) NOT NULL, label JSON NOT NULL, position INT NOT NULL, active TINYINT NOT NULL, UNIQUE INDEX UNIQ_2245CA4577153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE profile_fields ADD CONSTRAINT FK_16CF84EF78D16A7F FOREIGN KEY (profile_set_id) REFERENCES profile_sets (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE company_entities ADD profile_data JSON DEFAULT NULL, ADD npwp VARCHAR(255) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_487B71889E37A971 ON company_entities (npwp)');
        $this->addSql('ALTER TABLE users ADD profile_data JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne(<<<'SQL'
            SELECT EXISTS(SELECT 1 FROM profile_sets)
                OR EXISTS(SELECT 1 FROM users WHERE profile_data IS NOT NULL)
                OR EXISTS(SELECT 1 FROM company_entities WHERE profile_data IS NOT NULL OR npwp IS NOT NULL)
            SQL), 'Preserve profile definitions and values before rolling back.');

        $this->addSql('ALTER TABLE profile_fields DROP FOREIGN KEY FK_16CF84EF78D16A7F');
        $this->addSql('DROP TABLE profile_fields');
        $this->addSql('DROP TABLE profile_sets');
        $this->addSql('DROP INDEX UNIQ_487B71889E37A971 ON company_entities');
        $this->addSql('ALTER TABLE company_entities DROP profile_data, DROP npwp');
        $this->addSql('ALTER TABLE users DROP profile_data');
    }
}
