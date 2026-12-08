<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds the hashed token of the users' calendar feed URLs.
 */
final class Version20261208090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the calendar feed token to users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD calendar_token_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E925F693DF ON app_user (calendar_token_hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_88BDF3E925F693DF');
        $this->addSql('ALTER TABLE app_user DROP calendar_token_hash');
    }
}
