<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Whether users watched talks, at the venue or as a recording; private to each user.
 */
final class Version20261211090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add talk_watch';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE talk_watch (id UUID NOT NULL, venue_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, recording_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, user_id UUID NOT NULL, talk_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_32347281A76ED3956F0601D5 ON talk_watch (user_id, talk_id)');
        $this->addSql('CREATE INDEX IDX_32347281A76ED395 ON talk_watch (user_id)');
        $this->addSql('CREATE INDEX IDX_323472816F0601D5 ON talk_watch (talk_id)');
        $this->addSql('ALTER TABLE talk_watch ADD CONSTRAINT FK_32347281A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk_watch ADD CONSTRAINT FK_323472816F0601D5 FOREIGN KEY (talk_id) REFERENCES talk (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE talk_watch DROP CONSTRAINT FK_32347281A76ED395');
        $this->addSql('ALTER TABLE talk_watch DROP CONSTRAINT FK_323472816F0601D5');
        $this->addSql('DROP TABLE talk_watch');
    }
}
