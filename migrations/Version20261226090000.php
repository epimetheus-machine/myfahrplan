<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The address of a conference's c3nav map, set by an admin, to link its rooms to.
 */
final class Version20261226090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add conference.c3nav_url';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conference ADD c3nav_url TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conference DROP c3nav_url');
    }
}
