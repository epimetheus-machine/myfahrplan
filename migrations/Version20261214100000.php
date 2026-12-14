<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * When an import first found a room. Existing rooms count from their
 * conference's creation: they are not new.
 */
final class Version20261214100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add created_at to rooms';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE room ADD created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('UPDATE room SET created_at = conference.created_at FROM conference WHERE conference.id = room.conference_id');
        $this->addSql('ALTER TABLE room ALTER created_at SET NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE room DROP created_at');
    }
}
