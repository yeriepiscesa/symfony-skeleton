<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224045334 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store application settings as named options';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE options (option_name VARCHAR(64) NOT NULL, option_value LONGTEXT NOT NULL, PRIMARY KEY (option_name)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->addSql("INSERT INTO options (option_name, option_value) VALUES
            ('application_name', 'SIM'), ('logo', ''), ('timezone', 'Asia/Jakarta'),
            ('number_format', '1,234.56'), ('default_language', 'en'), ('date_format', 'dd/MM/yyyy')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE options');
    }
}
