<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Where a talk without a room takes place, as free text: schedule.v2.json
 * has talks that are not placed in one of the conference's rooms.
 */
final class Version20261219090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add talk.location';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE talk ADD location VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE talk DROP location');
    }
}
