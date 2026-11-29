<?php

namespace App\Service\Orebut;

use App\Entity\ApcApprentissageCritique;
use App\Entity\ApcComposanteEssentielle;
use App\Entity\ApcNiveau;
use App\Entity\ApcParcours;
use App\Entity\ApcReferentiel;
use App\Entity\ApcRessource;
use App\Entity\ApcSae;
use App\Entity\ApcSituationProfessionnelle;
use App\Entity\Competence;
use App\Entity\Departement;
use App\Exception\ImportErrorType;
use App\Exception\ImportException;
use Doctrine\ORM\EntityManagerInterface;

class OrebutSynchronizer
{
    private RapportSynchro $rapport;

    private \DateTimeImmutable $maintenant;

    private ?\Closure $onProgress = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReferentielProvider $provider,
    ) {
    }

    public function synchroniser(
        string $sigle,
        int $annee,
        ?\Closure $onStart = null,
        ?\Closure $onProgress = null,
    ): RapportSynchro {
        $sigle = trim($sigle);
        if ('' === $sigle) {
            throw new ImportException(ImportErrorType::DonneesInvalides, 'Le sigle OréBUT est vide.');
        }

        $this->rapport = new RapportSynchro();
        $this->maintenant = new \DateTimeImmutable();
        $this->onProgress = $onProgress;

        try {
            $data = $this->provider->recuperer($sigle, $annee);

            $onStart?->__invoke($data->total());

            $this->entityManager->beginTransaction();
            $this->appliquer($data, $this->departement($data));
            $this->entityManager->flush();
            $this->entityManager->commit();
        } catch (\Throwable $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $this->entityManager->rollback();
            }

            throw $e instanceof ImportException
                ? $e
                : new ImportException(ImportErrorType::ImportEchoue, 'La synchronisation OréBUT a échoué, aucune donnée modifiée.', $e);
        }

        return $this->rapport;
    }

    private function departement(ReferentielData $data): Departement
    {
        $repository = $this->entityManager->getRepository(Departement::class);
        $departement = $repository->findOneBy(['sigle' => $data->sigle]);
        if (null !== $departement) {
            return $departement;
        }

        $libelle = $data->libelle ?? $data->sigle;
        foreach ($repository->findBy(['libelle' => [$data->sigle, $libelle]]) as $existant) {
            throw new ImportException(
                ImportErrorType::DonneesInvalides,
                '' === trim((string) $existant->getSigle())
                    ? sprintf('Le département « %s » existe déjà sans sigle OréBUT, renseignez le sigle %s.', $existant->getLibelle(), $data->sigle)
                    : sprintf('Le département « %s » existe déjà avec le sigle %s.', $existant->getLibelle(), $existant->getSigle())
            );
        }

        $departement = (new Departement())
            ->setSigle($data->sigle)
            ->setLibelle($libelle)
            ->setDescription($data->description);
        $this->entityManager->persist($departement);
        $this->rapport->departementCree = $libelle;

        return $departement;
    }

    private function appliquer(ReferentielData $data, Departement $departement): void
    {
        $referentiel = $this->referentiel($data, $departement);

        $parcours = $this->elements(
            ApcParcours::class,
            'parcours',
            $data->parcours,
            ['ApcReferentiel' => [$referentiel]],
            ['libelle', 'code'],
            fn (ApcParcours $p) => $p->setApcReferentiel($referentiel),
        );
        $competences = $this->elements(
            Competence::class,
            'competence',
            $data->competences,
            ['referentiel' => [$referentiel]],
            ['libelle', 'nomCourt', 'couleur', 'numero'],
            fn (Competence $c) => $c->setReferentiel($referentiel),
        );
        $niveaux = $this->elements(
            ApcNiveau::class,
            'niveau',
            $data->niveaux,
            ['competences' => $competences],
            ['libelle', 'ordre'],
            fn (ApcNiveau $n, array $d) => $n->setCompetences($competences[$d['competence']]),
        );
        $acs = $this->elements(
            ApcApprentissageCritique::class,
            'apprentissageCritique',
            $data->apprentissagesCritiques,
            ['niveaux' => $niveaux],
            ['libelle', 'code'],
            fn (ApcApprentissageCritique $ac, array $d) => $ac->setNiveaux($niveaux[$d['niveau']]),
        );
        $this->elements(
            ApcComposanteEssentielle::class,
            'composanteEssentielle',
            $data->composantesEssentielles,
            ['competence' => $competences],
            ['libelle', 'ordre', 'code'],
            fn (ApcComposanteEssentielle $ce, array $d) => $ce->setCompetence($competences[$d['competence']]),
        );
        $this->elements(
            ApcSituationProfessionnelle::class,
            'situationProfessionnelle',
            $data->situationsProfessionnelles,
            ['competence' => $competences],
            ['libelle'],
            fn (ApcSituationProfessionnelle $sp, array $d) => $sp->setCompetence($competences[$d['competence']]),
        );
        $ressources = $this->elements(
            ApcRessource::class,
            'ressource',
            $data->ressources,
            ['referentiel' => [$referentiel]],
            ['libelle', 'codeMatiere', 'description', 'semestreOrdre'],
            fn (ApcRessource $r) => $r->setReferentiel($referentiel),
        );
        $saes = $this->elements(
            ApcSae::class,
            'sae',
            $data->saes,
            ['referentiel' => [$referentiel]],
            ['libelle', 'codeMatiere', 'description', 'semestreOrdre', 'portfolio'],
            fn (ApcSae $s) => $s->setReferentiel($referentiel),
        );

        $parcoursParNiveau = array_fill_keys(array_keys($data->niveaux), []);
        foreach ($data->parcours as $idParcours => $d) {
            foreach ($d['niveaux'] as $idNiveau) {
                if (isset($data->niveaux[$idNiveau])) {
                    $parcoursParNiveau[$idNiveau][] = $idParcours;
                } else {
                    $this->rapport->liensIgnores[] = ['type' => 'parcours-niveau', 'source' => $idParcours, 'cible' => $idNiveau];
                }
            }
        }
        foreach ($parcoursParNiveau as $idNiveau => $ids) {
            $niveau = $niveaux[$idNiveau];
            $this->liens('niveau-parcours', $idNiveau, $niveau->getApcParcours(), $ids, $data->parcours, $parcours, $niveau->addApcParcour(...), $niveau->removeApcParcour(...));
        }
        foreach ($data->saes as $idSae => $d) {
            $sae = $saes[$idSae];
            $this->liens('sae-apprentissageCritique', $idSae, $sae->getApprentissagesCritiques(), $d['apprentissagesCritiques'], $data->apprentissagesCritiques, $acs, $sae->addApprentissageCritique(...), $sae->removeApprentissageCritique(...));
            $this->liens('sae-ressource', $idSae, $sae->getRessources(), $d['ressources'], $data->ressources, $ressources, $sae->addRessource(...), $sae->removeRessource(...));
        }
    }

    private function referentiel(ReferentielData $data, Departement $departement): ApcReferentiel
    {
        $referentiel = $this->entityManager->getRepository(ApcReferentiel::class)
            ->findOneBy(['code' => $data->sigle, 'annee_publication' => $data->annee]);

        $existe = null !== $referentiel;
        if (!$existe) {
            $referentiel = (new ApcReferentiel())->setCode($data->sigle)->setAnneePublication($data->annee);
            $this->entityManager->persist($referentiel);
        }

        $this->mettreAJour('referentiel', null, $referentiel, $existe, [
            'libelle' => sprintf('BUT %s - PN %d', $data->libelle ?? $data->sigle, $data->annee),
            'description' => $data->description,
        ]);
        $referentiel->setDateVersionOrebut($data->dateVersion);
        $referentiel->setDepartement($departement);

        return $referentiel;
    }

    /**
     * @template T of object
     *
     * @param class-string<T>             $classe
     * @param array<int, array>           $donnees
     * @param array<string, array<object>> $perimetre champ parent => parents, pour repérer les éléments disparus
     * @param list<string>                $champs
     * @param \Closure(T, array): mixed   $rattacher
     *
     * @return array<int, T> indexé par orebutId, éléments disparus compris
     */
    private function elements(
        string $classe,
        string $type,
        array $donnees,
        array $perimetre,
        array $champs,
        \Closure $rattacher,
    ): array {
        $repository = $this->entityManager->getRepository($classe);

        $champParent = array_key_first($perimetre);
        $parents = array_values(array_filter($perimetre[$champParent], fn (object $p) => null !== $p->getId()));

        $existants = [];
        $trouves = [] === $parents ? [] : $repository->findBy([$champParent => $parents]);
        if ([] !== $donnees) {
            array_push($trouves, ...$repository->findBy(['orebutId' => array_keys($donnees)]));
        }
        foreach ($trouves as $entite) {
            if (null !== $entite->getOrebutId()) {
                $existants[$entite->getOrebutId()] = $entite;
            }
        }

        $actifs = array_filter($existants, fn (object $e) => !$e->isSupprimeOrebut());
        if ([] === $donnees && [] !== $actifs) {
            throw new ImportException(
                ImportErrorType::DonneesInvalides,
                sprintf('OréBUT ne renvoie plus aucun élément de type « %s », synchronisation annulée.', $type)
            );
        }

        $resultat = $existants;
        foreach ($donnees as $id => $d) {
            $entite = $existants[$id] ?? null;
            $existe = null !== $entite;
            if (!$existe) {
                $entite = (new $classe())->setOrebutId($id);
                $this->entityManager->persist($entite);
            }

            $rattacher($entite, $d);
            $this->mettreAJour($type, $id, $entite, $existe, array_intersect_key($d, array_flip($champs)));
            $resultat[$id] = $entite;
            $this->onProgress?->__invoke();
        }

        foreach (array_diff_key($actifs, $donnees) as $id => $entite) {
            $entite->setOrebutSupprimeLe($this->maintenant);
            $this->rapport->supprimes[] = ['type' => $type, 'id' => $id, 'libelle' => $entite->getLibelle()];
        }

        return $resultat;
    }

    private function mettreAJour(string $type, ?int $id, object $entite, bool $existe, array $valeurs): void
    {
        $ligne = ['type' => $type, 'id' => $id, 'libelle' => $valeurs['libelle']];
        $snapshot = $entite->getOrebutSnapshot() ?? [];
        $modifies = [];

        foreach ($valeurs as $champ => $valeur) {
            $suffixe = ucfirst($champ);
            $actuelle = $entite->{('portfolio' === $champ ? 'is' : 'get') . $suffixe}();

            if ($existe) {
                $precedente = $snapshot[$champ] ?? null;
                if ($precedente !== $valeur) {
                    $modifies[] = $champ;
                }
                if ($actuelle !== $precedente && $actuelle !== $valeur) {
                    $this->rapport->valeursLocalesRemplacees[] = $ligne + ['champ' => $champ, 'valeur' => $actuelle];
                }
            }

            if ($actuelle !== $valeur) {
                $entite->{'set' . $suffixe}($valeur);
            }
        }

        if (!$existe) {
            $this->rapport->ajoutes[] = $ligne;
        } elseif ($entite->isSupprimeOrebut()) {
            $this->rapport->restaures[] = $ligne;
        } elseif ([] !== $modifies) {
            $this->rapport->modifies[] = $ligne + ['champs' => $modifies];
        }

        $entite->setOrebutSupprimeLe(null);
        if (!$existe || [] !== $modifies) {
            $entite->setOrebutSnapshot($valeurs);
        }
    }

    /**
     * @param iterable<object>   $actuels
     * @param list<int>          $attendus
     * @param array<int, array>  $donneesCibles
     * @param array<int, object> $cibles
     */
    private function liens(
        string $type,
        int $source,
        iterable $actuels,
        array $attendus,
        array $donneesCibles,
        array $cibles,
        \Closure $ajouter,
        \Closure $retirer,
    ): void {
        $presents = [];
        foreach ($actuels as $cible) {
            if (null !== $cible->getOrebutId()) {
                $presents[$cible->getOrebutId()] = $cible;
            }
        }

        $valides = [];
        foreach ($attendus as $id) {
            $lien = ['type' => $type, 'source' => $source, 'cible' => $id];
            if (!isset($donneesCibles[$id])) {
                $this->rapport->liensIgnores[] = $lien;
                continue;
            }
            $valides[$id] = true;
            if (!isset($presents[$id])) {
                $ajouter($cibles[$id]);
                $this->rapport->liensAjoutes[] = $lien;
            }
        }

        foreach (array_diff_key($presents, $valides) as $id => $cible) {
            $retirer($cible);
            $this->rapport->liensRetires[] = ['type' => $type, 'source' => $source, 'cible' => $id];
        }
    }
}
