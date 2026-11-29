<?php

namespace App\Service\Orebut;

/**
 * Référentiel national, indépendant de sa source. Chaque tableau est indexé par l'identifiant OréBUT.
 */
final readonly class ReferentielData
{
    /**
     * @param array<int, array{libelle: ?string, code: ?string, niveaux: list<int>}>                           $parcours
     * @param array<int, array{libelle: ?string, nomCourt: ?string, couleur: ?string, numero: ?int}>           $competences
     * @param array<int, array{competence: int, libelle: ?string, ordre: ?int}>                                $niveaux
     * @param array<int, array{niveau: int, libelle: ?string, code: ?string}>                                  $apprentissagesCritiques
     * @param array<int, array{competence: int, libelle: ?string, ordre: ?int, code: ?string}>                 $composantesEssentielles
     * @param array<int, array{competence: int, libelle: ?string}>                                             $situationsProfessionnelles
     * @param array<int, array{libelle: ?string, codeMatiere: ?string, description: ?string, semestreOrdre: ?int}> $ressources
     * @param array<int, array{libelle: ?string, codeMatiere: ?string, description: ?string, semestreOrdre: ?int, portfolio: bool, apprentissagesCritiques: list<int>, ressources: list<int>}> $saes
     */
    public function __construct(
        public string $sigle,
        public int $annee,
        public ?string $libelle,
        public ?string $description,
        public ?\DateTimeImmutable $dateVersion,
        public array $parcours,
        public array $competences,
        public array $niveaux,
        public array $apprentissagesCritiques,
        public array $composantesEssentielles,
        public array $situationsProfessionnelles,
        public array $ressources,
        public array $saes,
    ) {
    }

    public function total(): int
    {
        return count($this->parcours) + count($this->competences) + count($this->niveaux)
            + count($this->apprentissagesCritiques) + count($this->composantesEssentielles)
            + count($this->situationsProfessionnelles) + count($this->ressources) + count($this->saes);
    }
}
