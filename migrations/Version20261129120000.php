<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'OréBUT : SAÉ et ressources liées au référentiel et à un ordre de semestre, adaptations locales, liens trace -> composantes/situations';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE apc_sae DROP FOREIGN KEY FK_E1FA9EBF5577AFDB');
        $this->addSql('DROP INDEX IDX_E1FA9EBF5577AFDB ON apc_sae');
        $this->addSql('DROP INDEX uniq_sae_semestre_code_matiere ON apc_sae');
        $this->addSql('ALTER TABLE apc_sae DROP semestre_id, ADD semestre_ordre INT DEFAULT NULL, ADD referentiel_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE apc_sae ADD CONSTRAINT FK_E1FA9EBF805DB139 FOREIGN KEY (referentiel_id) REFERENCES apc_referentiel (id)');
        $this->addSql('CREATE INDEX IDX_E1FA9EBF805DB139 ON apc_sae (referentiel_id)');
        $this->addSql('ALTER TABLE apc_ressource DROP FOREIGN KEY FK_CE4B8BB5577AFDB');
        $this->addSql('DROP INDEX IDX_CE4B8BB5577AFDB ON apc_ressource');
        $this->addSql('DROP INDEX uniq_ressource_semestre_code_matiere ON apc_ressource');
        $this->addSql('ALTER TABLE apc_ressource DROP semestre_id, ADD semestre_ordre INT DEFAULT NULL, ADD referentiel_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE apc_ressource ADD CONSTRAINT FK_CE4B8BB805DB139 FOREIGN KEY (referentiel_id) REFERENCES apc_referentiel (id)');
        $this->addSql('CREATE INDEX IDX_CE4B8BB805DB139 ON apc_ressource (referentiel_id)');
        $this->addSql('ALTER TABLE apc_sae ADD libelle_local LONGTEXT DEFAULT NULL, ADD description_locale LONGTEXT DEFAULT NULL, ADD adaptation_modifiee_le DATETIME DEFAULT NULL, ADD adaptation_auteur_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE apc_sae ADD CONSTRAINT FK_E1FA9EBFB781127D FOREIGN KEY (adaptation_auteur_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_E1FA9EBFB781127D ON apc_sae (adaptation_auteur_id)');
        $this->addSql('ALTER TABLE apc_ressource ADD libelle_local LONGTEXT DEFAULT NULL, ADD description_locale LONGTEXT DEFAULT NULL, ADD adaptation_modifiee_le DATETIME DEFAULT NULL, ADD adaptation_auteur_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE apc_ressource ADD CONSTRAINT FK_CE4B8BBB781127D FOREIGN KEY (adaptation_auteur_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_CE4B8BBB781127D ON apc_ressource (adaptation_auteur_id)');
        $this->addSql('ALTER TABLE apc_apprentissage_critique ADD libelle_local LONGTEXT DEFAULT NULL, ADD description_locale LONGTEXT DEFAULT NULL, ADD adaptation_modifiee_le DATETIME DEFAULT NULL, ADD adaptation_auteur_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE apc_apprentissage_critique ADD CONSTRAINT FK_A99B947AB781127D FOREIGN KEY (adaptation_auteur_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_A99B947AB781127D ON apc_apprentissage_critique (adaptation_auteur_id)');
        $this->addSql('ALTER TABLE apc_situation_professionnelle ADD libelle_local LONGTEXT DEFAULT NULL, ADD description_locale LONGTEXT DEFAULT NULL, ADD adaptation_modifiee_le DATETIME DEFAULT NULL, ADD adaptation_auteur_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE apc_situation_professionnelle ADD CONSTRAINT FK_29E092C3B781127D FOREIGN KEY (adaptation_auteur_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_29E092C3B781127D ON apc_situation_professionnelle (adaptation_auteur_id)');
        $this->addSql('ALTER TABLE apc_composante_essentielle ADD libelle_local LONGTEXT DEFAULT NULL, ADD description_locale LONGTEXT DEFAULT NULL, ADD adaptation_modifiee_le DATETIME DEFAULT NULL, ADD adaptation_auteur_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE apc_composante_essentielle ADD CONSTRAINT FK_AC23ECFFB781127D FOREIGN KEY (adaptation_auteur_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_AC23ECFFB781127D ON apc_composante_essentielle (adaptation_auteur_id)');
        $this->addSql('CREATE TABLE trace_composante_essentielle (trace_id INT NOT NULL, apc_composante_essentielle_id INT NOT NULL, INDEX IDX_85164765BE0D4B70 (trace_id), INDEX IDX_8516476588753CE3 (apc_composante_essentielle_id), PRIMARY KEY (trace_id, apc_composante_essentielle_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE trace_composante_essentielle ADD CONSTRAINT FK_85164765BE0D4B70 FOREIGN KEY (trace_id) REFERENCES trace (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE trace_composante_essentielle ADD CONSTRAINT FK_8516476588753CE3 FOREIGN KEY (apc_composante_essentielle_id) REFERENCES apc_composante_essentielle (id) ON DELETE CASCADE');
        $this->addSql('CREATE TABLE trace_situation_professionnelle (trace_id INT NOT NULL, apc_situation_professionnelle_id INT NOT NULL, INDEX IDX_C2240ECDBE0D4B70 (trace_id), INDEX IDX_C2240ECD16D5E7E0 (apc_situation_professionnelle_id), PRIMARY KEY (trace_id, apc_situation_professionnelle_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE trace_situation_professionnelle ADD CONSTRAINT FK_C2240ECDBE0D4B70 FOREIGN KEY (trace_id) REFERENCES trace (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE trace_situation_professionnelle ADD CONSTRAINT FK_C2240ECD16D5E7E0 FOREIGN KEY (apc_situation_professionnelle_id) REFERENCES apc_situation_professionnelle (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE trace_composante_essentielle');
        $this->addSql('DROP TABLE trace_situation_professionnelle');
        $this->addSql('ALTER TABLE apc_sae DROP FOREIGN KEY FK_E1FA9EBFB781127D');
        $this->addSql('DROP INDEX IDX_E1FA9EBFB781127D ON apc_sae');
        $this->addSql('ALTER TABLE apc_sae DROP libelle_local, DROP description_locale, DROP adaptation_modifiee_le, DROP adaptation_auteur_id');
        $this->addSql('ALTER TABLE apc_ressource DROP FOREIGN KEY FK_CE4B8BBB781127D');
        $this->addSql('DROP INDEX IDX_CE4B8BBB781127D ON apc_ressource');
        $this->addSql('ALTER TABLE apc_ressource DROP libelle_local, DROP description_locale, DROP adaptation_modifiee_le, DROP adaptation_auteur_id');
        $this->addSql('ALTER TABLE apc_apprentissage_critique DROP FOREIGN KEY FK_A99B947AB781127D');
        $this->addSql('DROP INDEX IDX_A99B947AB781127D ON apc_apprentissage_critique');
        $this->addSql('ALTER TABLE apc_apprentissage_critique DROP libelle_local, DROP description_locale, DROP adaptation_modifiee_le, DROP adaptation_auteur_id');
        $this->addSql('ALTER TABLE apc_situation_professionnelle DROP FOREIGN KEY FK_29E092C3B781127D');
        $this->addSql('DROP INDEX IDX_29E092C3B781127D ON apc_situation_professionnelle');
        $this->addSql('ALTER TABLE apc_situation_professionnelle DROP libelle_local, DROP description_locale, DROP adaptation_modifiee_le, DROP adaptation_auteur_id');
        $this->addSql('ALTER TABLE apc_composante_essentielle DROP FOREIGN KEY FK_AC23ECFFB781127D');
        $this->addSql('DROP INDEX IDX_AC23ECFFB781127D ON apc_composante_essentielle');
        $this->addSql('ALTER TABLE apc_composante_essentielle DROP libelle_local, DROP description_locale, DROP adaptation_modifiee_le, DROP adaptation_auteur_id');
        $this->addSql('ALTER TABLE apc_sae DROP FOREIGN KEY FK_E1FA9EBF805DB139');
        $this->addSql('DROP INDEX IDX_E1FA9EBF805DB139 ON apc_sae');
        $this->addSql('ALTER TABLE apc_sae DROP semestre_ordre, DROP referentiel_id, ADD semestre_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE apc_sae ADD CONSTRAINT FK_E1FA9EBF5577AFDB FOREIGN KEY (semestre_id) REFERENCES semestre (id)');
        $this->addSql('CREATE INDEX IDX_E1FA9EBF5577AFDB ON apc_sae (semestre_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_sae_semestre_code_matiere ON apc_sae (semestre_id, code_matiere)');
        $this->addSql('ALTER TABLE apc_ressource DROP FOREIGN KEY FK_CE4B8BB805DB139');
        $this->addSql('DROP INDEX IDX_CE4B8BB805DB139 ON apc_ressource');
        $this->addSql('ALTER TABLE apc_ressource DROP semestre_ordre, DROP referentiel_id, ADD semestre_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE apc_ressource ADD CONSTRAINT FK_CE4B8BB5577AFDB FOREIGN KEY (semestre_id) REFERENCES semestre (id)');
        $this->addSql('CREATE INDEX IDX_CE4B8BB5577AFDB ON apc_ressource (semestre_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_ressource_semestre_code_matiere ON apc_ressource (semestre_id, code_matiere)');
    }
}
