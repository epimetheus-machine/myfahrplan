<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates the tables for the users' marks, comments and tags, and adds the
 * conference day to talks (filled by the next import).
 */
final class Version20261207140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the talk_mark, talk_comment and talk_tag tables; add talk.day';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE talk_comment (id UUID NOT NULL, body TEXT NOT NULL, visibility VARCHAR(20) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, edited_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, user_id UUID NOT NULL, talk_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_5D30A2E36F0601D58B8E8428 ON talk_comment (talk_id, created_at)');
        $this->addSql('CREATE INDEX IDX_5D30A2E3A76ED395 ON talk_comment (user_id)');
        $this->addSql('CREATE INDEX IDX_5D30A2E36F0601D5 ON talk_comment (talk_id)');
        $this->addSql('CREATE TABLE talk_mark (id UUID NOT NULL, level VARCHAR(20) NOT NULL, visibility VARCHAR(20) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, talk_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_84518A2DA76ED3956F0601D5 ON talk_mark (user_id, talk_id)');
        $this->addSql('CREATE INDEX IDX_84518A2DA76ED395 ON talk_mark (user_id)');
        $this->addSql('CREATE INDEX IDX_84518A2D6F0601D5 ON talk_mark (talk_id)');
        $this->addSql('CREATE TABLE talk_tag (id UUID NOT NULL, label VARCHAR(50) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, talk_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9E8BFF4AA76ED3956F0601D5EA750E8 ON talk_tag (user_id, talk_id, label)');
        $this->addSql('CREATE INDEX IDX_9E8BFF4AA76ED395 ON talk_tag (user_id)');
        $this->addSql('CREATE INDEX IDX_9E8BFF4A6F0601D5 ON talk_tag (talk_id)');
        $this->addSql('ALTER TABLE talk_comment ADD CONSTRAINT FK_5D30A2E3A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk_comment ADD CONSTRAINT FK_5D30A2E36F0601D5 FOREIGN KEY (talk_id) REFERENCES talk (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk_mark ADD CONSTRAINT FK_84518A2DA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk_mark ADD CONSTRAINT FK_84518A2D6F0601D5 FOREIGN KEY (talk_id) REFERENCES talk (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk_tag ADD CONSTRAINT FK_9E8BFF4AA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk_tag ADD CONSTRAINT FK_9E8BFF4A6F0601D5 FOREIGN KEY (talk_id) REFERENCES talk (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk ADD day DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE talk_comment');
        $this->addSql('DROP TABLE talk_mark');
        $this->addSql('DROP TABLE talk_tag');
        $this->addSql('ALTER TABLE talk DROP day');
    }
}
