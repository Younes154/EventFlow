<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204094534 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ticket 2 : événements Stripe déjà traités';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE processed_stripe_event (id VARCHAR(255) NOT NULL, PRIMARY KEY (id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE processed_stripe_event');
    }
}
