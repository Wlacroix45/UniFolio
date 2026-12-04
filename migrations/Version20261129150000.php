<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'OréBUT : retrait des contraintes uniques incompatibles avec les données OréBUT';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_competence_referentiel_numero ON competence');
        $this->addSql('DROP INDEX uniq_ac_niveau_code ON apc_apprentissage_critique');
        $this->addSql('DROP INDEX uniq_composante_competence_ordre ON apc_composante_essentielle');
        $this->addSql('DROP INDEX uniq_niveau_competence_ordre ON apc_niveau');
        $this->addSql('DROP INDEX uniq_parcours_referentiel_code ON apc_parcours');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX uniq_competence_referentiel_numero ON competence (referentiel_id, numero)');
        $this->addSql('CREATE UNIQUE INDEX uniq_ac_niveau_code ON apc_apprentissage_critique (niveaux_id, code)');
        $this->addSql('CREATE UNIQUE INDEX uniq_composante_competence_ordre ON apc_composante_essentielle (competence_id, ordre)');
        $this->addSql('CREATE UNIQUE INDEX uniq_niveau_competence_ordre ON apc_niveau (competences_id, ordre)');
        $this->addSql('CREATE UNIQUE INDEX uniq_parcours_referentiel_code ON apc_parcours (apc_referentiel_id, code)');
    }
}
