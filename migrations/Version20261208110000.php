<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds speaker identities across conferences, favorites and name-match
 * suggestions. Existing persons are linked by the next import or by
 * bin/console app:speakers:link.
 */
final class Version20261208110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add speaker identities, favorites and match suggestions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE speaker_favorite (id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, speaker_identity_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_EDA10C43A76ED3954CD0B683 ON speaker_favorite (user_id, speaker_identity_id)');
        $this->addSql('CREATE INDEX IDX_EDA10C43A76ED395 ON speaker_favorite (user_id)');
        $this->addSql('CREATE INDEX IDX_EDA10C434CD0B683 ON speaker_favorite (speaker_identity_id)');
        $this->addSql('CREATE TABLE speaker_identity (id UUID NOT NULL, name VARCHAR(255) NOT NULL, normalized_name VARCHAR(255) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_EFF16B5ED69C0128 ON speaker_identity (normalized_name)');
        $this->addSql('CREATE TABLE speaker_match_suggestion (id UUID NOT NULL, reason VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, conference_person_id UUID NOT NULL, speaker_identity_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_D737197B6DD7EADF4CD0B683 ON speaker_match_suggestion (conference_person_id, speaker_identity_id)');
        $this->addSql('CREATE INDEX IDX_D737197B6DD7EADF ON speaker_match_suggestion (conference_person_id)');
        $this->addSql('CREATE INDEX IDX_D737197B4CD0B683 ON speaker_match_suggestion (speaker_identity_id)');
        $this->addSql('ALTER TABLE speaker_favorite ADD CONSTRAINT FK_EDA10C43A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE speaker_favorite ADD CONSTRAINT FK_EDA10C434CD0B683 FOREIGN KEY (speaker_identity_id) REFERENCES speaker_identity (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE speaker_match_suggestion ADD CONSTRAINT FK_D737197B6DD7EADF FOREIGN KEY (conference_person_id) REFERENCES conference_person (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE speaker_match_suggestion ADD CONSTRAINT FK_D737197B4CD0B683 FOREIGN KEY (speaker_identity_id) REFERENCES speaker_identity (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE conference_person ADD speaker_identity_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE conference_person ADD CONSTRAINT FK_1D0F0C294CD0B683 FOREIGN KEY (speaker_identity_id) REFERENCES speaker_identity (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_1D0F0C292B6FCFB2 ON conference_person (guid)');
        $this->addSql('CREATE INDEX IDX_1D0F0C29953C1C61 ON conference_person (source_id)');
        $this->addSql('CREATE INDEX IDX_1D0F0C294CD0B683 ON conference_person (speaker_identity_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conference_person DROP CONSTRAINT FK_1D0F0C294CD0B683');
        $this->addSql('DROP INDEX IDX_1D0F0C292B6FCFB2');
        $this->addSql('DROP INDEX IDX_1D0F0C29953C1C61');
        $this->addSql('DROP INDEX IDX_1D0F0C294CD0B683');
        $this->addSql('ALTER TABLE conference_person DROP speaker_identity_id');
        $this->addSql('ALTER TABLE speaker_favorite DROP CONSTRAINT FK_EDA10C43A76ED395');
        $this->addSql('ALTER TABLE speaker_favorite DROP CONSTRAINT FK_EDA10C434CD0B683');
        $this->addSql('ALTER TABLE speaker_match_suggestion DROP CONSTRAINT FK_D737197B6DD7EADF');
        $this->addSql('ALTER TABLE speaker_match_suggestion DROP CONSTRAINT FK_D737197B4CD0B683');
        $this->addSql('DROP TABLE speaker_favorite');
        $this->addSql('DROP TABLE speaker_match_suggestion');
        $this->addSql('DROP TABLE speaker_identity');
    }
}
