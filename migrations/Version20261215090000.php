<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Whether a talk will be recorded, if the schedule says so; null if it does not.
 */
final class Version20261215090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add do_not_record to talks';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE talk ADD do_not_record BOOLEAN DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE talk DROP do_not_record');
    }
}
