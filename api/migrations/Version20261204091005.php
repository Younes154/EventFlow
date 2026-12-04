<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204091005 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ticket 2 : page de paiement Stripe des inscriptions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE registration ADD checkout_session_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_62A8A7A7DA6D31C4 ON registration (checkout_session_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_62A8A7A7DA6D31C4');
        $this->addSql('ALTER TABLE registration DROP checkout_session_id');
    }
}
