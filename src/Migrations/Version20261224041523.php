<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224041523 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create user entities, groups and roles and move admin assignments to roles';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_entities (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, name VARCHAR(120) NOT NULL, UNIQUE INDEX UNIQ_B06180E577153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->addSql('CREATE TABLE user_groups (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, name VARCHAR(120) NOT NULL, UNIQUE INDEX UNIQ_953F224D77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->addSql('CREATE TABLE user_roles (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, name VARCHAR(120) NOT NULL, level INT DEFAULT 1 NOT NULL, is_superadmin TINYINT DEFAULT 0 NOT NULL, UNIQUE INDEX UNIQ_54FCD59F77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->addSql('CREATE TABLE user_entity_memberships (user_id INT NOT NULL, entity_id INT NOT NULL, INDEX IDX_A824FB5EA76ED395 (user_id), INDEX IDX_A824FB5E81257D5D (entity_id), PRIMARY KEY (user_id, entity_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->addSql('CREATE TABLE user_group_memberships (user_id INT NOT NULL, group_id INT NOT NULL, INDEX IDX_5BFDE39CA76ED395 (user_id), INDEX IDX_5BFDE39CFE54D947 (group_id), PRIMARY KEY (user_id, group_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->addSql('CREATE TABLE user_role_assignments (user_id INT NOT NULL, role_id INT NOT NULL, INDEX IDX_7FC84A89A76ED395 (user_id), INDEX IDX_7FC84A89D60322AC (role_id), PRIMARY KEY (user_id, role_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
        $this->addSql('ALTER TABLE user_entity_memberships ADD CONSTRAINT FK_A824FB5EA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_entity_memberships ADD CONSTRAINT FK_A824FB5E81257D5D FOREIGN KEY (entity_id) REFERENCES user_entities (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE user_group_memberships ADD CONSTRAINT FK_5BFDE39CA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_group_memberships ADD CONSTRAINT FK_5BFDE39CFE54D947 FOREIGN KEY (group_id) REFERENCES user_groups (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE user_role_assignments ADD CONSTRAINT FK_7FC84A89A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_role_assignments ADD CONSTRAINT FK_7FC84A89D60322AC FOREIGN KEY (role_id) REFERENCES user_roles (id) ON DELETE RESTRICT');
        $this->addSql("INSERT INTO user_roles (code, name) SELECT 'ADMIN', 'Administrator' WHERE EXISTS (SELECT 1 FROM users WHERE admin = 1)");
        $this->addSql("INSERT INTO user_role_assignments (user_id, role_id) SELECT u.id, r.id FROM users u JOIN user_roles r ON r.code = 'ADMIN' WHERE u.admin = 1");
        $this->addSql('ALTER TABLE users DROP admin');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD admin TINYINT NOT NULL DEFAULT 0');
        $this->addSql("UPDATE users u JOIN user_role_assignments a ON a.user_id = u.id JOIN user_roles r ON a.role_id = r.id SET u.admin = 1 WHERE r.code = 'ADMIN' OR r.is_superadmin = 1");
        $this->addSql('ALTER TABLE user_entity_memberships DROP FOREIGN KEY FK_A824FB5EA76ED395');
        $this->addSql('ALTER TABLE user_entity_memberships DROP FOREIGN KEY FK_A824FB5E81257D5D');
        $this->addSql('ALTER TABLE user_group_memberships DROP FOREIGN KEY FK_5BFDE39CA76ED395');
        $this->addSql('ALTER TABLE user_group_memberships DROP FOREIGN KEY FK_5BFDE39CFE54D947');
        $this->addSql('ALTER TABLE user_role_assignments DROP FOREIGN KEY FK_7FC84A89A76ED395');
        $this->addSql('ALTER TABLE user_role_assignments DROP FOREIGN KEY FK_7FC84A89D60322AC');
        $this->addSql('DROP TABLE user_entities');
        $this->addSql('DROP TABLE user_groups');
        $this->addSql('DROP TABLE user_roles');
        $this->addSql('DROP TABLE user_entity_memberships');
        $this->addSql('DROP TABLE user_group_memberships');
        $this->addSql('DROP TABLE user_role_assignments');

    }
}
