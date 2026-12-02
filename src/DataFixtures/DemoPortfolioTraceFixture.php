<?php

namespace App\DataFixtures;

use App\Entity\Bibliotheque;
use App\Entity\OrdrePage;
use App\Entity\OrdreTrace;
use App\Entity\Page;
use App\Entity\Portfolio;
use App\Entity\Trace;
use App\Entity\Validation;
use App\Enum\ConceptionIaEnum;
use App\Enum\RealisationIaEnum;
use App\Repository\ApcNiveauRepository;
use App\Repository\BibliothequeRepository;
use App\Repository\EnseignantRepository;
use App\Repository\EtudiantRepository;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Jeu de test pour visualiser les pages "Portfolios" et "Traces".
 * Chargement : php bin/console doctrine:fixtures:load --append --group=demo
 * Nécessite que les fixtures de base (UsersFixture...) soient déjà chargées.
 */
class DemoPortfolioTraceFixture extends Fixture implements FixtureGroupInterface
{
    public function __construct(
        private readonly EtudiantRepository $etudiantRepository,
        private readonly BibliothequeRepository $bibliothequeRepository,
        private readonly EnseignantRepository $enseignantRepository,
        private readonly ApcNiveauRepository $apcNiveauRepository,
    ) {
    }

    public static function getGroups(): array
    {
        return ['demo'];
    }

    public function load(ObjectManager $manager): void
    {
        $etudiant = $this->etudiantRepository->findOneBy(['username' => 'etudiant']);
        if (!$etudiant) {
            throw new \RuntimeException("Étudiant 'etudiant' introuvable : charge d'abord les fixtures de base.");
        }
        $biblio = $this->bibliothequeRepository->findOneBy(['etudiant' => $etudiant]);
        if (!$biblio) {
            $biblio = (new Bibliotheque())->setEtudiant($etudiant);
            $manager->persist($biblio);
        }
        $enseignant = $this->enseignantRepository->findOneBy(['username' => 'enseignant']);
        $niveaux = $this->apcNiveauRepository->findBy([], null, 4);

        // --- Traces ---
        $defs = [
            ['TraceTypeLien', 'Dépôt GitHub SAE 3.01', 'Code source du projet UniFolio.', ['https://github.com/example/unifolio', 'https://example.org/doc'], 'Lien vers le dépôt', 'Développement'],
            ['TraceTypeImage', 'Maquette Figma', 'Maquettes haute fidélité du dashboard.', ['/files_directory/banniere.jpg'], 'Écran principal', 'Conception'],
            ['TraceTypePdf', 'Rapport de stage', 'Rapport final de la période en entreprise.', [], 'Rapport PDF', 'Stage'],
            ['TraceTypeVideo', 'Démo soutenance', 'Vidéo de présentation du projet.', ['https://www.youtube.com/watch?v=dQw4w9WgXcQ'], 'Démo', 'Soutenance'],
            ['TraceTypeLien', 'Veille technologique', 'Synthèse de veille sur Symfony 7.', ['https://symfony.com/blog'], 'Blog Symfony', 'Veille'],
            ['TraceTypeImage', 'Schéma de base de données', 'MCD/MLD de la base.', ['/files_directory/banniere.jpg'], 'MCD', 'Base de données'],
        ];

        $makeTraces = function (array $etats) use ($defs, $biblio, $enseignant, $niveaux, $manager): array {
        $traces = [];
        foreach ($defs as $i => [$type, $titre, $desc, $contenu, $legende, $contexte]) {
            $t = new Trace();
            $t->setBibliotheque($biblio)
                ->setTypeTrace($type)
                ->setTitre('[DEMO] ' . $titre)
                ->setDescription($desc)
                ->setContenu($contenu)
                ->setLegende($legende)
                ->setContexte($contexte)
                ->setOrdre($i + 1)
                ->setDateCreation(new \DateTimeImmutable('-' . (30 - $i * 4) . ' days'))
                ->setDateRealisation(new \DateTime('-' . (35 - $i * 4) . ' days'));
            $t->setConceptionIa(ConceptionIaEnum::AUCUN);
            $t->setRealisationIa(RealisationIaEnum::PEU);
            $manager->persist($t);
            $traces[] = $t;

            // Validations d'exemple (états variés) si des niveaux existent
            if ($niveaux && $enseignant) {
                $v = (new Validation())
                    ->setTrace($t)
                    ->setEnseignant($enseignant)
                    ->setApcNiveau($niveaux[$i % count($niveaux)])
                    ->setEtat($etats[$i])
                    ->setDateCreation(new \DateTime());
                $manager->persist($v);
            }
        }
        return $traces;
        };

        // --- Portfolios ---
        // [intitulé, description, optSearch, états de validation des 6 traces, statut]
        $portfolios = [
            ['[DEMO] Portfolio BUT3 - Développement', 'Mon parcours de développeur web.', true, [0, 0, 0, 0, 0, 0], 'a_evaluer'],
            ['[DEMO] Portfolio Stage', "Synthèse de mon stage de fin d'études.", false, [0, 1, 2, 0, 3, 0], 'en_cours'],
            ['[DEMO] Portfolio Compétences', 'Bilan de mes compétences validées.', true, [1, 2, 3, 1, 2, 3], 'evalue'],
        ];

        $annee = $etudiant->getSemestre()?->getAnnee();

        foreach ($portfolios as $p => [$intitule, $desc, $search, $etats, $statut]) {
            $portfolio = new Portfolio();
            $portfolio->setIntitule($intitule)
                ->setDescription($desc)
                ->setVisibilite(true)
                ->setOptSearch($search)
                ->setEtudiant($etudiant)
                ->setDateCreation(new \DateTime('-' . (20 - $p * 5) . ' days'))
                ->setDateModification(new \DateTime('-' . (10 - $p * 3) . ' days'));
            // Requis par le dashboard : le portfolio doit être de l'année du semestre de l'étudiant
            $portfolio->setAnnee($annee);
            if ($statut === 'en_cours') {
                $portfolio->setDateBrouillonEvaluation(new \DateTimeImmutable('-1 day'));
            } elseif ($statut === 'evalue') {
                $portfolio->setDateValidationEvaluation(new \DateTimeImmutable('-1 day'));
                $portfolio->setValidateurEvaluation($enseignant);
            }
            $manager->persist($portfolio);
            $traces = $makeTraces($etats);

            // 2 pages par portfolio, avec 3 traces chacune
            for ($n = 1; $n <= 2; $n++) {
                $page = new Page();
                $page->setIntitule("Page $n - " . ($n === 1 ? 'Projets' : 'Compétences'))
                    ->setDescription('Page de démonstration')
                    ->setOrdre($n)
                    ->addPortfolio($portfolio);
                $manager->persist($page);

                $op = (new OrdrePage())->setPage($page)->setPortfolio($portfolio)->setOrdre($n);
                $manager->persist($op);

                foreach (array_slice($traces, ($n - 1) * 3, 3) as $k => $trace) {
                    $page->addTrace($trace);
                    $ot = (new OrdreTrace())->setTrace($trace)->setPage($page)->setOrdre($k + 1);
                    $manager->persist($ot);
                }
            }
        }

        $manager->flush();
    }
}
