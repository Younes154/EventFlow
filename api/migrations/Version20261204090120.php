<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204090120 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ticket 2 : prix des événements en centimes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event ADD price INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event DROP price');
    }
}
