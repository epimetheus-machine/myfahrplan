<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Optional avatar images of users, re-encoded as small WebP images.
 */
final class Version20261212090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add user avatars';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_avatar (image BYTEA NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (user_id))');
        $this->addSql('ALTER TABLE user_avatar ADD CONSTRAINT FK_73256912A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE app_user ADD avatar_version VARCHAR(16) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_avatar DROP CONSTRAINT FK_73256912A76ED395');
        $this->addSql('DROP TABLE user_avatar');
        $this->addSql('ALTER TABLE app_user DROP avatar_version');
    }
}
