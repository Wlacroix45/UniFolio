<?php

namespace App\Tests\Service;

use App\Entity\Evaluation;
use App\Entity\GrilleCritere;
use App\Entity\GrilleEvaluation;
use App\Entity\GrilleNiveau;
use App\Enum\EvaluationGrilleStatutEnum;
use App\Service\EvaluationSnapshotService;
use PHPUnit\Framework\TestCase;

class EvaluationSnapshotServiceTest extends TestCase
{
    private EvaluationSnapshotService $service;

    protected function setUp(): void
    {
        $this->service = new EvaluationSnapshotService();
    }

    public function testValiderFigeLeSnapshotEtResisteAuxModificationsDeLaGrille(): void
    {
        $grille = $this->creerGrilleExemple();
        $niveauAcquis = $grille->getNiveaux()->get(1);
        $critere = $grille->getCriteres()->get(0);

        $evaluation = (new Evaluation())
            ->setGrilleEvaluation($grille)
            ->setCommentaireGeneral('Très bon portfolio.')
            ->setReponses([
                $critere->getId() => [
                    'niveauId' => $niveauAcquis->getId(),
                    'commentaire' => 'Traces pertinentes.',
                ],
            ]);

        $this->service->valider($evaluation);

        self::assertTrue($evaluation->isValidee());
        self::assertSame(EvaluationGrilleStatutEnum::VALIDEE, $evaluation->getStatut());
        self::assertNotNull($evaluation->getDateValidation());
        self::assertNotNull($evaluation->getSnapshotGrille());

        // On modifie ensuite la grille source, son critère et son niveau
        $grille->setTitre('Grille modifiée après validation');
        $critere->setLibelle('Critère renommé');
        $niveauAcquis->setLibelle('Niveau renommé');
        $niveauAcquis->setValeur(99);

        // L'affichage doit toujours renvoyer les données figées au moment de la validation
        $donnees = $this->service->getDonneesAffichage($evaluation);

        self::assertSame('Grille BUT 2', $donnees['grille']['titre']);
        self::assertSame('Qualité des preuves', $donnees['criteres'][0]['libelle']);
        self::assertSame('Acquis', $donnees['criteres'][0]['niveauChoisi']['libelle']);
        self::assertSame(2, $donnees['criteres'][0]['niveauChoisi']['valeur']);
        self::assertSame('Traces pertinentes.', $donnees['criteres'][0]['commentaire']);
        self::assertSame('Très bon portfolio.', $donnees['commentaireGeneral']);
        self::assertArrayHasKey('dateValidation', $donnees);
    }

    public function testValiderResisteALaSuppressionDeLaGrilleSource(): void
    {
        $grille = $this->creerGrilleExemple();
        $evaluation = (new Evaluation())->setGrilleEvaluation($grille);

        $this->service->valider($evaluation);

        // Simule un ON DELETE SET NULL après suppression de la grille
        $evaluation->setGrilleEvaluation(null);

        $donnees = $this->service->getDonneesAffichage($evaluation);

        self::assertSame('Grille BUT 2', $donnees['grille']['titre']);
        self::assertCount(1, $donnees['criteres']);
        self::assertCount(2, $donnees['niveaux']);
    }

    public function testBrouillonEnCoursRefleteLaGrilleEnDirect(): void
    {
        $grille = $this->creerGrilleExemple();
        $evaluation = (new Evaluation())->setGrilleEvaluation($grille);

        $grille->setTitre('Titre mis à jour en brouillon');
        $donnees = $this->service->getDonneesAffichage($evaluation);

        self::assertFalse($evaluation->isValidee());
        self::assertSame('Titre mis à jour en brouillon', $donnees['grille']['titre']);
    }

    public function testDoubleValidationDeclencheUneException(): void
    {
        $evaluation = (new Evaluation())->setGrilleEvaluation($this->creerGrilleExemple());
        $this->service->valider($evaluation);

        $this->expectException(\LogicException::class);
        $this->service->valider($evaluation);
    }

    public function testValidationSansGrilleDeclencheUneException(): void
    {
        $evaluation = new Evaluation();

        $this->expectException(\LogicException::class);
        $this->service->valider($evaluation);
    }

    private function creerGrilleExemple(): GrilleEvaluation
    {
        $grille = (new GrilleEvaluation())
            ->setTitre('Grille BUT 2')
            ->setDescription('Grille de référence');
        $this->setId($grille, 10);

        $niveau1 = (new GrilleNiveau())->setLibelle('En cours')->setValeur(1)->setOrdre(1);
        $this->setId($niveau1, 101);

        $niveau2 = (new GrilleNiveau())->setLibelle('Acquis')->setValeur(2)->setOrdre(2);
        $this->setId($niveau2, 102);

        $critere = (new GrilleCritere())
            ->setLibelle('Qualité des preuves')
            ->setDescription('Pertinence des traces fournies')
            ->setOrdre(1);
        $this->setId($critere, 201);

        $grille->addNiveau($niveau1);
        $grille->addNiveau($niveau2);
        $grille->addCritere($critere);

        return $grille;
    }

    private function setId(object $entity, int $id): void
    {
        $prop = new \ReflectionProperty($entity, 'id');
        $prop->setValue($entity, $id);
    }
}