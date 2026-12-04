<?php

namespace App\Service;

use App\Entity\Evaluation;
use App\Entity\GrilleNiveau;
use App\Enum\EvaluationGrilleStatutEnum;

class EvaluationSnapshotService
{
    /**
     * Valide définitivement une évaluation et fige une copie non modifiable
     * de la grille, des niveaux choisis et des remarques.
     */
    public function valider(Evaluation $evaluation): void
    {
        if ($evaluation->isValidee()) {
            throw new \LogicException('Cette évaluation est déjà validée et ne peut plus être modifiée.');
        }

        if ($evaluation->getGrilleEvaluation() === null) {
            throw new \LogicException('Impossible de valider une évaluation sans grille associée.');
        }

        $now = new \DateTimeImmutable();

        $snapshot = $this->construireStructure($evaluation);
        $snapshot['dateValidation'] = $now->format(\DateTimeInterface::ATOM);

        $evaluation->setSnapshotGrille($snapshot);
        $evaluation->setStatut(EvaluationGrilleStatutEnum::VALIDEE);
        $evaluation->setDateValidation($now);
        $evaluation->touch();
    }

    /**
     * Retourne les données prêtes à afficher dans Twig :
     * - le snapshot figé si l'évaluation est validée (immunisé contre les modifs de la grille source)
     * - la structure construite en direct si l'évaluation est encore en cours
     *
     * @return array<string, mixed>
     */
    public function getDonneesAffichage(Evaluation $evaluation): array
    {
        if ($evaluation->isValidee() && $evaluation->getSnapshotGrille() !== null) {
            return $evaluation->getSnapshotGrille();
        }

        return $this->construireStructure($evaluation);
    }

    /**
     * Construit le tableau complet (grille + niveaux + critères + réponses).
     *
     * @return array<string, mixed>
     */
    private function construireStructure(Evaluation $evaluation): array
    {
        $grille = $evaluation->getGrilleEvaluation();
        if ($grille === null) {
            return [
                'grille' => null,
                'niveaux' => [],
                'criteres' => [],
                'commentaireGeneral' => $evaluation->getCommentaireGeneral(),
            ];
        }

        $niveauxParId = [];
        $niveaux = [];
        foreach ($grille->getNiveaux() as $niveau) {
            $niveauData = [
                'id' => $niveau->getId(),
                'libelle' => $niveau->getLibelle(),
                'valeur' => $niveau->getValeur(),
                'ordre' => $niveau->getOrdre(),
            ];
            $niveaux[] = $niveauData;

            if ($niveau->getId() !== null) {
                $niveauxParId[$niveau->getId()] = $niveauData;
            }
        }

        $reponses = $evaluation->getReponses();
        $criteres = [];
        foreach ($grille->getCriteres() as $critere) {
            $critereId = $critere->getId();
            $reponse = $critereId !== null
                ? ($reponses[$critereId] ?? $reponses[(string) $critereId] ?? null)
                : null;

            $niveauChoisi = null;
            if (is_array($reponse) && isset($reponse['niveauId']) && $reponse['niveauId'] !== null) {
                $niveauId = (int) $reponse['niveauId'];
                $niveauChoisi = $niveauxParId[$niveauId] ?? null;
            }

            $criteres[] = [
                'id' => $critereId,
                'libelle' => $critere->getLibelle(),
                'description' => $critere->getDescription(),
                'ordre' => $critere->getOrdre(),
                'niveauChoisi' => $niveauChoisi,
                'commentaire' => is_array($reponse) ? ($reponse['commentaire'] ?? null) : null,
            ];
        }

        return [
            'grille' => [
                'id' => $grille->getId(),
                'titre' => $grille->getTitre(),
                'description' => $grille->getDescription(),
                'visibilite' => $grille->getVisibilite()->value,
            ],
            'niveaux' => $niveaux,
            'criteres' => $criteres,
            'commentaireGeneral' => $evaluation->getCommentaireGeneral(),
        ];
    }
}