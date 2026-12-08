<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds groups, their members, the groups of invitations and the users'
 * default visibility of marks and comments.
 */
final class Version20261208100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add groups and the default visibility of users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE group_membership (id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, group_id UUID NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5132B337FE54D947A76ED395 ON group_membership (group_id, user_id)');
        $this->addSql('CREATE INDEX IDX_5132B337FE54D947 ON group_membership (group_id)');
        $this->addSql('CREATE INDEX IDX_5132B337A76ED395 ON group_membership (user_id)');
        $this->addSql('CREATE TABLE invitation_group (invitation_id UUID NOT NULL, group_id UUID NOT NULL, PRIMARY KEY (invitation_id, group_id))');
        $this->addSql('CREATE INDEX IDX_10BD0E4A35D7AF0 ON invitation_group (invitation_id)');
        $this->addSql('CREATE INDEX IDX_10BD0E4FE54D947 ON invitation_group (group_id)');
        $this->addSql('CREATE TABLE user_group (id UUID NOT NULL, name VARCHAR(100) NOT NULL, description VARCHAR(500) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8F02BF9D5E237E06 ON user_group (name)');
        $this->addSql('ALTER TABLE group_membership ADD CONSTRAINT FK_5132B337FE54D947 FOREIGN KEY (group_id) REFERENCES user_group (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE group_membership ADD CONSTRAINT FK_5132B337A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE invitation_group ADD CONSTRAINT FK_10BD0E4A35D7AF0 FOREIGN KEY (invitation_id) REFERENCES invitation (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE invitation_group ADD CONSTRAINT FK_10BD0E4FE54D947 FOREIGN KEY (group_id) REFERENCES user_group (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE app_user ADD default_visibility VARCHAR(20) DEFAULT \'private\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE group_membership DROP CONSTRAINT FK_5132B337FE54D947');
        $this->addSql('ALTER TABLE group_membership DROP CONSTRAINT FK_5132B337A76ED395');
        $this->addSql('ALTER TABLE invitation_group DROP CONSTRAINT FK_10BD0E4A35D7AF0');
        $this->addSql('ALTER TABLE invitation_group DROP CONSTRAINT FK_10BD0E4FE54D947');
        $this->addSql('DROP TABLE group_membership');
        $this->addSql('DROP TABLE invitation_group');
        $this->addSql('DROP TABLE user_group');
        $this->addSql('ALTER TABLE app_user DROP default_visibility');
    }
}
