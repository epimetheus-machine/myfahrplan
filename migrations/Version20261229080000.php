<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The rooms that users hide in the schedule.
 */
final class Version20261229080000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add hidden_room';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE hidden_room (id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, room_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_FBA44C37A76ED39554177093 ON hidden_room (user_id, room_id)');
        $this->addSql('CREATE INDEX IDX_FBA44C37A76ED395 ON hidden_room (user_id)');
        $this->addSql('CREATE INDEX IDX_FBA44C3754177093 ON hidden_room (room_id)');
        $this->addSql('ALTER TABLE hidden_room ADD CONSTRAINT FK_FBA44C37A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE hidden_room ADD CONSTRAINT FK_FBA44C3754177093 FOREIGN KEY (room_id) REFERENCES room (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE hidden_room DROP CONSTRAINT FK_FBA44C37A76ED395');
        $this->addSql('ALTER TABLE hidden_room DROP CONSTRAINT FK_FBA44C3754177093');
        $this->addSql('DROP TABLE hidden_room');
    }
}
