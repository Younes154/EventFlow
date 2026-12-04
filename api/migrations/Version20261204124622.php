<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204124622 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ticket 3 : identifiant du billet';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE registration ADD ticket_code VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_62A8A7A745CE25A0 ON registration (ticket_code)');
        // Les inscriptions déjà confirmées reçoivent aussi leur billet.
        $this->addSql("UPDATE registration SET ticket_code = REPLACE(gen_random_uuid()::text, '-', '') WHERE status <> 'pending_payment'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_62A8A7A745CE25A0');
        $this->addSql('ALTER TABLE registration DROP ticket_code');
    }
}
