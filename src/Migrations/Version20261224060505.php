<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224060505 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Scope user roles by entity and group and order memberships by primary and priority';
    }

    public function up(Schema $schema): void
    {
        // Independent lists cannot tell us which group belongs to which entity.
        $this->abortIf((bool) $this->connection->fetchOne(<<<'SQL'
            SELECT 1 FROM users u
            LEFT JOIN user_entity_memberships e ON e.user_id = u.id
            LEFT JOIN user_group_memberships g ON g.user_id = u.id
            LEFT JOIN user_role_assignments a ON a.user_id = u.id
            LEFT JOIN user_roles r ON r.id = a.role_id
            GROUP BY u.id
            HAVING COUNT(DISTINCT e.entity_id) > 1 OR COUNT(DISTINCT g.group_id) > 1
                OR COUNT(e.entity_id) <> COUNT(g.group_id)
                OR (COUNT(e.entity_id) > 0 AND COUNT(a.role_id) = 0)
                OR (COUNT(e.entity_id) = 0 AND MIN(r.is_superadmin) = 0)
            LIMIT 1
            SQL), 'Resolve ambiguous or incomplete entity/group/role assignments before migrating.');

        $this->addSql(<<<'SQL'
            ALTER TABLE user_role_assignments
                ADD id INT AUTO_INCREMENT NOT NULL,
                ADD is_primary TINYINT DEFAULT 0 NOT NULL,
                ADD priority INT DEFAULT 1 NOT NULL,
                ADD entity_id INT DEFAULT NULL,
                ADD group_id INT DEFAULT NULL,
                DROP PRIMARY KEY, ADD PRIMARY KEY (id),
                ADD UNIQUE INDEX uniq_user_membership (user_id, entity_id, group_id, role_id),
                ADD INDEX IDX_7FC84A8981257D5D (entity_id),
                ADD INDEX IDX_7FC84A89FE54D947 (group_id),
                ADD CONSTRAINT FK_7FC84A8981257D5D FOREIGN KEY (entity_id) REFERENCES user_entities (id) ON DELETE RESTRICT,
                ADD CONSTRAINT FK_7FC84A89FE54D947 FOREIGN KEY (group_id) REFERENCES user_groups (id) ON DELETE RESTRICT
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE user_role_assignments a
            LEFT JOIN user_entity_memberships e ON e.user_id = a.user_id
            LEFT JOIN user_group_memberships g ON g.user_id = a.user_id
            LEFT JOIN (SELECT user_id, COUNT(*) AS total FROM user_role_assignments WHERE active = 1 GROUP BY user_id) n
                ON n.user_id = a.user_id
            SET a.entity_id = e.entity_id, a.group_id = g.group_id, a.is_primary = IF(a.active AND n.total = 1, 1, 0)
            SQL);
        $this->addSql('DROP TABLE user_entity_memberships, user_group_memberships');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Independent lists cannot preserve scoped roles, primary or priority.');
    }
}
