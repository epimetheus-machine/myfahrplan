<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * pretalx's short talk code, by which other tools (e.g. halfnarp) refer to
 * talks. Filled from the talk URL for talks already imported; the next import
 * sets it from the schedule.
 */
final class Version20261218090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add talk.code';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE talk ADD code VARCHAR(50) DEFAULT NULL');
        $this->addSql("UPDATE talk SET code = substring(url from '/talk/([A-Z0-9]{4,20})/?(?:[?#].*)?$') WHERE url ~ '/talk/[A-Z0-9]*[A-Z][A-Z0-9]*/?(?:[?#].*)?$'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE talk DROP code');
    }
}
