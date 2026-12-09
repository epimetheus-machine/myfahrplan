<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds notification settings (e-mail and ntfy) and delivery tracking.
 * Existing notifications count as delivered, so they are not sent out.
 */
final class Version20261209100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add notification settings and delivery tracking';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE notification_settings (id UUID NOT NULL, types JSON NOT NULL, ntfy_url VARCHAR(255) DEFAULT NULL, ntfy_token VARCHAR(255) DEFAULT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B0559860A76ED395 ON notification_settings (user_id)');
        $this->addSql('ALTER TABLE notification_settings ADD CONSTRAINT FK_B0559860A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE notification ADD delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('UPDATE notification SET delivered_at = created_at');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notification_settings DROP CONSTRAINT FK_B0559860A76ED395');
        $this->addSql('DROP TABLE notification_settings');
        $this->addSql('ALTER TABLE notification DROP delivered_at');
    }
}
