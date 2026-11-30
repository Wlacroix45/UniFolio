<?php

namespace App\Service\Orebut;

use App\Exception\ImportErrorType;
use App\Exception\ImportException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class OrebutApiProvider implements ReferentielProvider
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%orebut_api_url%')]
        private readonly string $apiUrl,
    ) {
    }

    public function recuperer(string $sigle, int $annee): ReferentielData
    {
        $specialite = $this->specialite($sigle, $annee);
        $base = '/specialite/' . rawurlencode($sigle);

        $competences = $niveaux = $acs = $composantes = $situations = [];
        foreach ($this->get($base . '/competences', $annee) as $c) {
            $idCompetence = $this->id($c);
            $competences[$idCompetence] = [
                'libelle' => $c['libelle'] ?? null,
                'nomCourt' => $c['nom_court'] ?? null,
                'couleur' => $c['couleur'] ?? null,
                'numero' => $c['numero'] ?? null,
            ];
            foreach ($this->liste($c, 'apcNiveaux') as $n) {
                $idNiveau = $this->id($n);
                $niveaux[$idNiveau] = [
                    'competence' => $idCompetence,
                    'libelle' => $n['libelle'] ?? null,
                    'ordre' => $n['ordre'] ?? null,
                ];
                foreach ($this->liste($n, 'apcApprentissageCritiques') as $ac) {
                    $acs[$this->id($ac)] = [
                        'niveau' => $idNiveau,
                        'libelle' => $ac['libelle'] ?? null,
                        'code' => $ac['code'] ?? null,
                    ];
                }
            }
            foreach ($this->liste($c, 'apcComposanteEssentielles') as $ce) {
                $composantes[$this->id($ce)] = [
                    'competence' => $idCompetence,
                    'libelle' => $ce['libelle'] ?? null,
                    'ordre' => $ce['ordre'] ?? null,
                    'code' => $ce['code'] ?? null,
                ];
            }
            foreach ($this->liste($c, 'apcSituationProfessionnelles') as $sp) {
                $situations[$this->id($sp)] = [
                    'competence' => $idCompetence,
                    'libelle' => $sp['libelle'] ?? null,
                ];
            }
        }

        if ([] === $competences) {
            throw new ImportException(
                ImportErrorType::DonneesInvalides,
                sprintf('Aucune compétence dans OréBUT pour %s (PN %d).', $sigle, $annee)
            );
        }

        $ressources = [];
        foreach ($this->get($base . '/ressources', $annee) as $r) {
            $ressources[$this->id($r)] = $this->matiere($r);
        }

        $saes = [];
        foreach ($this->get($base . '/saes', $annee) as $s) {
            $saes[$this->id($s)] = $this->matiere($s) + [
                'portfolio' => (bool) ($s['portfolio'] ?? false),
                'apprentissagesCritiques' => $this->idsLies($s, 'apcSaeApprentissageCritiques', 'apprentissageCritique'),
                'ressources' => $this->idsLies($s, 'apcSaeRessources', 'ressource'),
            ];
        }

        $parcours = [];
        foreach ($this->liste($specialite, 'apcParcours') as $p) {
            $parcours[$this->id($p)] = [
                'libelle' => $p['libelle'] ?? null,
                'code' => $p['code'] ?? null,
                'niveaux' => $this->idsLies($p, 'apcParcoursNiveaux', 'niveau'),
            ];
        }

        return new ReferentielData(
            $sigle,
            $annee,
            $specialite['libelle'] ?? null,
            $specialite['textePresentation'] ?? null,
            $this->dateVersion($specialite),
            $parcours,
            $competences,
            $niveaux,
            $acs,
            $composantes,
            $situations,
            $ressources,
            $saes,
        );
    }

    public function sigles(int $annee): array
    {
        $sigles = [];
        foreach ($this->get('/departements', $annee) as $specialite) {
            if (is_array($specialite) && '' !== trim((string) ($specialite['sigle'] ?? ''))) {
                $sigles[] = $specialite['sigle'];
            }
        }

        if ([] === $sigles) {
            throw new ImportException(
                ImportErrorType::DonneesInvalides,
                sprintf('Aucune spécialité dans OréBUT (PN %d).', $annee)
            );
        }

        return $sigles;
    }

    private function specialite(string $sigle, int $annee): array
    {
        foreach ($this->get('/departements', $annee) as $specialite) {
            if (is_array($specialite) && ($specialite['sigle'] ?? null) === $sigle) {
                return $specialite;
            }
        }

        throw new ImportException(
            ImportErrorType::DonneesInvalides,
            sprintf('Spécialité introuvable dans OréBUT : %s', $sigle)
        );
    }

    private function get(string $chemin, int $annee): array
    {
        try {
            $donnees = $this->httpClient->request('GET', $this->apiUrl . $chemin, [
                'query' => ['annee' => $annee],
                'headers' => ['Accept' => 'application/json'],
                'timeout' => 60,
                'verify_peer' => true,
                'verify_host' => true,
            ])->toArray();
        } catch (HttpExceptionInterface $e) {
            throw new ImportException(
                ImportErrorType::SourceInaccessible,
                sprintf('OréBUT a répondu %d pour %s.', $e->getResponse()->getStatusCode(), $chemin),
                $e
            );
        } catch (ExceptionInterface $e) {
            throw new ImportException(
                ImportErrorType::SourceInaccessible,
                sprintf('OréBUT inaccessible ou réponse illisible pour %s.', $chemin),
                $e
            );
        }

        if (!array_is_list($donnees)) {
            throw new ImportException(
                ImportErrorType::DonneesInvalides,
                sprintf('Réponse OréBUT inattendue pour %s.', $chemin)
            );
        }

        return $donnees;
    }

    private function liste(array $element, string $cle): array
    {
        $liste = $element[$cle] ?? null;
        if (!is_array($liste)) {
            throw new ImportException(
                ImportErrorType::DonneesInvalides,
                sprintf('Donnée OréBUT manquante : %s', $cle)
            );
        }

        return $liste;
    }

    private function id(mixed $element): int
    {
        if (!is_array($element) || !is_int($element['id'] ?? null)) {
            throw new ImportException(ImportErrorType::DonneesInvalides, 'Élément OréBUT sans identifiant.');
        }

        return $element['id'];
    }

    private function idsLies(array $element, string $cle, string $cible): array
    {
        $ids = [];
        foreach ($this->liste($element, $cle) as $lien) {
            $ids[] = $this->id($lien[$cible] ?? null);
        }

        return array_values(array_unique($ids));
    }

    private function matiere(array $matiere): array
    {
        return [
            'libelle' => $matiere['libelle'] ?? null,
            'codeMatiere' => $matiere['codeMatiere'] ?? null,
            'description' => $matiere['description'] ?? null,
            'semestreOrdre' => $matiere['semestre']['ordreLmd'] ?? null,
        ];
    }

    private function dateVersion(array $specialite): ?\DateTimeImmutable
    {
        $dates = [];
        foreach (['dateVersionCompetence', 'dateVersionFormation'] as $cle) {
            if (!empty($specialite[$cle])) {
                try {
                    $dates[] = new \DateTimeImmutable($specialite[$cle]);
                } catch (\Exception $e) {
                    throw new ImportException(
                        ImportErrorType::DonneesInvalides,
                        sprintf('Date OréBUT invalide : %s', $cle),
                        $e
                    );
                }
            }
        }

        return [] === $dates ? null : max($dates);
    }
}
