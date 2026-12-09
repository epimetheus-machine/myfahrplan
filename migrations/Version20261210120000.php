<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Groups are now for specific conferences. Existing groups shared across all
 * conferences, so they are linked to every existing conference; new
 * conferences have to be added to groups explicitly.
 */
final class Version20261210120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Link groups to conferences';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_group_conference (group_id UUID NOT NULL, conference_id UUID NOT NULL, PRIMARY KEY (group_id, conference_id))');
        $this->addSql('CREATE INDEX IDX_3BCD10A7FE54D947 ON user_group_conference (group_id)');
        $this->addSql('CREATE INDEX IDX_3BCD10A7604B8382 ON user_group_conference (conference_id)');
        $this->addSql('ALTER TABLE user_group_conference ADD CONSTRAINT FK_3BCD10A7FE54D947 FOREIGN KEY (group_id) REFERENCES user_group (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE user_group_conference ADD CONSTRAINT FK_3BCD10A7604B8382 FOREIGN KEY (conference_id) REFERENCES conference (id) ON DELETE CASCADE NOT DEFERRABLE');
        // Keep what is shared today: every group with every conference.
        $this->addSql('INSERT INTO user_group_conference (group_id, conference_id) SELECT g.id, c.id FROM user_group g CROSS JOIN conference c');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE user_group_conference');
    }
}
