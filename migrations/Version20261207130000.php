<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates the tables for conferences, their rooms, persons and talks, and the
 * log of schedule imports.
 */
final class Version20261207130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the conference, room, conference_person, talk, talk_person, schedule_import and talk_change tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE conference (id UUID NOT NULL, slug VARCHAR(100) NOT NULL, title VARCHAR(255) NOT NULL, acronym VARCHAR(100) DEFAULT NULL, schedule_url TEXT NOT NULL, time_zone VARCHAR(64) NOT NULL, start_date DATE DEFAULT NULL, end_date DATE DEFAULT NULL, refresh_interval INT DEFAULT NULL, active BOOLEAN NOT NULL, etag VARCHAR(255) DEFAULT NULL, last_modified VARCHAR(100) DEFAULT NULL, content_hash VARCHAR(64) DEFAULT NULL, schedule_version VARCHAR(255) DEFAULT NULL, last_import_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_successful_import_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_911533C8989D9B62 ON conference (slug)');
        $this->addSql('CREATE TABLE conference_person (id UUID NOT NULL, source_key VARCHAR(255) NOT NULL, guid VARCHAR(36) DEFAULT NULL, source_id VARCHAR(50) DEFAULT NULL, name VARCHAR(255) NOT NULL, conference_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1D0F0C29604B8382DB64AEE8 ON conference_person (conference_id, source_key)');
        $this->addSql('CREATE INDEX IDX_1D0F0C29604B8382 ON conference_person (conference_id)');
        $this->addSql('CREATE TABLE room (id UUID NOT NULL, name VARCHAR(255) NOT NULL, guid VARCHAR(36) DEFAULT NULL, position INT NOT NULL, conference_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_729F519B604B83825E237E06 ON room (conference_id, name)');
        $this->addSql('CREATE INDEX IDX_729F519B604B8382 ON room (conference_id)');
        $this->addSql('CREATE TABLE schedule_import (id UUID NOT NULL, triggered_by VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, format VARCHAR(10) DEFAULT NULL, schedule_version VARCHAR(255) DEFAULT NULL, stats JSON NOT NULL, warnings JSON NOT NULL, error TEXT DEFAULT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, finished_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, conference_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_FF6F8A02604B8382D46F4E3 ON schedule_import (conference_id, started_at)');
        $this->addSql('CREATE INDEX IDX_FF6F8A02604B8382 ON schedule_import (conference_id)');
        $this->addSql('CREATE TABLE talk (id UUID NOT NULL, guid UUID NOT NULL, source_id VARCHAR(50) DEFAULT NULL, slug VARCHAR(255) DEFAULT NULL, title TEXT NOT NULL, subtitle TEXT DEFAULT NULL, abstract TEXT DEFAULT NULL, description TEXT DEFAULT NULL, track VARCHAR(255) DEFAULT NULL, type VARCHAR(100) DEFAULT NULL, language VARCHAR(20) DEFAULT NULL, starts_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, duration_minutes INT NOT NULL, url TEXT DEFAULT NULL, state VARCHAR(20) NOT NULL, sequence INT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, conference_id UUID NOT NULL, room_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_9F24D5BB604B838255A0507C ON talk (conference_id, starts_at)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9F24D5BB604B83822B6FCFB2 ON talk (conference_id, guid)');
        $this->addSql('CREATE INDEX IDX_9F24D5BB604B8382 ON talk (conference_id)');
        $this->addSql('CREATE INDEX IDX_9F24D5BB54177093 ON talk (room_id)');
        $this->addSql('CREATE TABLE talk_change (id UUID NOT NULL, type VARCHAR(20) NOT NULL, fields JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, talk_id UUID NOT NULL, schedule_import_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_887F7536F0601D58B8E8428 ON talk_change (talk_id, created_at)');
        $this->addSql('CREATE INDEX IDX_887F7536F0601D5 ON talk_change (talk_id)');
        $this->addSql('CREATE INDEX IDX_887F75379A41DA9 ON talk_change (schedule_import_id)');
        $this->addSql('CREATE TABLE talk_person (id UUID NOT NULL, position INT NOT NULL, talk_id UUID NOT NULL, person_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_7C0CD8056F0601D5217BBB47 ON talk_person (talk_id, person_id)');
        $this->addSql('CREATE INDEX IDX_7C0CD8056F0601D5 ON talk_person (talk_id)');
        $this->addSql('CREATE INDEX IDX_7C0CD805217BBB47 ON talk_person (person_id)');
        $this->addSql('ALTER TABLE conference_person ADD CONSTRAINT FK_1D0F0C29604B8382 FOREIGN KEY (conference_id) REFERENCES conference (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE room ADD CONSTRAINT FK_729F519B604B8382 FOREIGN KEY (conference_id) REFERENCES conference (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE schedule_import ADD CONSTRAINT FK_FF6F8A02604B8382 FOREIGN KEY (conference_id) REFERENCES conference (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk ADD CONSTRAINT FK_9F24D5BB604B8382 FOREIGN KEY (conference_id) REFERENCES conference (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk ADD CONSTRAINT FK_9F24D5BB54177093 FOREIGN KEY (room_id) REFERENCES room (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk_change ADD CONSTRAINT FK_887F7536F0601D5 FOREIGN KEY (talk_id) REFERENCES talk (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk_change ADD CONSTRAINT FK_887F75379A41DA9 FOREIGN KEY (schedule_import_id) REFERENCES schedule_import (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk_person ADD CONSTRAINT FK_7C0CD8056F0601D5 FOREIGN KEY (talk_id) REFERENCES talk (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE talk_person ADD CONSTRAINT FK_7C0CD805217BBB47 FOREIGN KEY (person_id) REFERENCES conference_person (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE talk_change');
        $this->addSql('DROP TABLE talk_person');
        $this->addSql('DROP TABLE talk');
        $this->addSql('DROP TABLE schedule_import');
        $this->addSql('DROP TABLE conference_person');
        $this->addSql('DROP TABLE room');
        $this->addSql('DROP TABLE conference');
    }
}
