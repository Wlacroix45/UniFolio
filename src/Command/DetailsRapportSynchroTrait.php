<?php

namespace App\Command;

use App\Service\Orebut\RapportSynchro;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

trait DetailsRapportSynchroTrait
{
    private function afficherDetails(SymfonyStyle $io, RapportSynchro $rapport): void
    {
        $element = fn (array $l) => sprintf('%s %s : %s', $l['type'], $l['id'] ?? '-', $l['libelle']);
        $lien = fn (array $l) => sprintf('%s : %d vers %d', $l['type'], $l['source'], $l['cible']);

        $this->afficherDetail($io, 'Modifiés', $rapport->modifies, fn (array $l) => $element($l) . ' (' . implode(', ', $l['champs']) . ')');
        $this->afficherDetail($io, 'Supprimés dans OréBUT', $rapport->supprimes, $element);
        $this->afficherDetail($io, 'Restaurés', $rapport->restaures, $element);
        $this->afficherDetail($io, 'Valeurs locales remplacées', $rapport->valeursLocalesRemplacees, fn (array $l) => sprintf('%s, %s : %s', $element($l), $l['champ'], var_export($l['valeur'], true)));
        $this->afficherDetail($io, 'Liens retirés', $rapport->liensRetires, $lien);

        if ($io->isVerbose()) {
            $this->afficherDetail($io, 'Ajoutés', $rapport->ajoutes, $element);
            $this->afficherDetail($io, 'Liens ajoutés', $rapport->liensAjoutes, $lien);
            $this->afficherDetail($io, 'Liens ignorés', $rapport->liensIgnores, $lien);
        }
    }

    private function afficherDetail(SymfonyStyle $io, string $titre, array $lignes, \Closure $formater): void
    {
        if ([] === $lignes) {
            return;
        }

        $io->section($titre);
        $io->listing(array_map(fn (array $l) => OutputFormatter::escape($formater($l)), $lignes));
    }
}
