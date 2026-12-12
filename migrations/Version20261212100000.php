<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Main stages, chosen by an admin, to narrow large schedules to.
 */
final class Version20261212100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add main stages to rooms';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE room ADD main_stage BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE room DROP main_stage');
    }
}
