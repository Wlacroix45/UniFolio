<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'OréBUT : id auto-incrémenté pour departement';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->changerId('INT AUTO_INCREMENT NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->changerId('INT NOT NULL');
    }

    private function changerId(string $type): void
    {
        $this->addSql('ALTER TABLE apc_referentiel DROP FOREIGN KEY FK_E744CC81CCF9E01E');
        $this->addSql('ALTER TABLE diplome DROP FOREIGN KEY FK_EB4C4D4ECCF9E01E');
        $this->addSql('ALTER TABLE enseignant_departement DROP FOREIGN KEY FK_53566F5FCCF9E01E');

        $this->addSql('ALTER TABLE departement CHANGE id id ' . $type);

        $this->addSql('ALTER TABLE apc_referentiel ADD CONSTRAINT FK_E744CC81CCF9E01E FOREIGN KEY (departement_id) REFERENCES departement (id)');
        $this->addSql('ALTER TABLE diplome ADD CONSTRAINT FK_EB4C4D4ECCF9E01E FOREIGN KEY (departement_id) REFERENCES departement (id)');
        $this->addSql('ALTER TABLE enseignant_departement ADD CONSTRAINT FK_53566F5FCCF9E01E FOREIGN KEY (departement_id) REFERENCES departement (id)');
    }
}
