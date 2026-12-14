<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * When users last reviewed the new talks of a conference.
 */
final class Version20261214090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add schedule_seen';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE schedule_seen (id UUID NOT NULL, seen_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, conference_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_441A2A43A76ED395604B8382 ON schedule_seen (user_id, conference_id)');
        $this->addSql('CREATE INDEX IDX_441A2A43A76ED395 ON schedule_seen (user_id)');
        $this->addSql('CREATE INDEX IDX_441A2A43604B8382 ON schedule_seen (conference_id)');
        $this->addSql('ALTER TABLE schedule_seen ADD CONSTRAINT FK_441A2A43A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE schedule_seen ADD CONSTRAINT FK_441A2A43604B8382 FOREIGN KEY (conference_id) REFERENCES conference (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE schedule_seen');
    }
}
