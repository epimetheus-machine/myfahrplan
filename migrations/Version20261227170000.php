<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A room's location on the conference's c3nav map, found by its name.
 */
final class Version20261227170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add room.c3nav_slug';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE room ADD c3nav_slug VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE room DROP c3nav_slug');
    }
}
