<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230135539 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Split user full names into first and optional last names';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD COLUMN IF NOT EXISTS first_name VARCHAR(120) DEFAULT NULL, ADD COLUMN IF NOT EXISTS last_name VARCHAR(120) DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE users
            SET first_name = REGEXP_SUBSTR(full_name, '[^[:space:]]+'),
                last_name = NULLIF(REGEXP_REPLACE(full_name, '^[[:space:]]*[^[:space:]]+[[:space:]]*|[[:space:]]+$', ''), '')
            SQL);
        $this->addSql('ALTER TABLE users MODIFY first_name VARCHAR(120) NOT NULL, DROP COLUMN full_name');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne(
            "SELECT 1 FROM users WHERE CHAR_LENGTH(CONCAT_WS(' ', first_name, last_name)) > 120 LIMIT 1",
        ), 'Shorten names exceeding the legacy 120-character limit before rolling back.');
        $this->addSql('ALTER TABLE users ADD COLUMN IF NOT EXISTS full_name VARCHAR(120) DEFAULT NULL');
        $this->addSql("UPDATE users SET full_name = CONCAT_WS(' ', first_name, last_name)");
        $this->addSql('ALTER TABLE users MODIFY full_name VARCHAR(120) NOT NULL, DROP COLUMN first_name, DROP COLUMN last_name');
    }
}
