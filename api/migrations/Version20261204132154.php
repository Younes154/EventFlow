<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204132154 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ticket 3 : envoi du billet';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE registration ADD ticket_sent_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE registration DROP ticket_sent_at');
    }
}
