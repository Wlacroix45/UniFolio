<?php

namespace App\Tests\Entity;

use App\Entity\Annee;
use App\Entity\ApcNiveau;
use App\Entity\ApcParcours;
use App\Entity\ApcReferentiel;
use App\Entity\Competence;
use App\Entity\Departement;
use App\Entity\Diplome;
use App\Entity\PortfolioTemplate;
use App\Entity\TemplateSection;
use App\Enum\PortfolioTemplateStatusEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class PortfolioTemplateTest extends TestCase
{
    public function testDefaultStatusIsDraft(): void
    {
        $template = new PortfolioTemplate();

        $this->assertSame(PortfolioTemplateStatusEnum::BROUILLON, $template->getStatut());
        $this->assertTrue($template->isDraft());
        $this->assertFalse($template->isPublished());
        $this->assertFalse($template->isArchived());
    }

    public function testPublishRequiresAtLeastOneSection(): void
    {
        $template = (new PortfolioTemplate())->setNom('Stage BUT2');

        $this->expectException(\LogicException::class);
        $template->publish();
    }

    public function testLifecycleDraftToPublishedToArchived(): void
    {
        $template = (new PortfolioTemplate())->setNom('Stage BUT2');
        $section = (new TemplateSection())->setOrdre(1)->setTitre('Introduction');
        $template->addSection($section);

        $template->publish();
        $this->assertSame(PortfolioTemplateStatusEnum::PUBLIE, $template->getStatut());
        $this->assertTrue($template->isPublished());

        $template->archive();
        $this->assertSame(PortfolioTemplateStatusEnum::ARCHIVE, $template->getStatut());
        $this->assertTrue($template->isArchived());
    }

    public function testPublishAlreadyPublishedThrowsException(): void
    {
        $template = (new PortfolioTemplate())->setNom('Stage BUT2');
        $template->addSection((new TemplateSection())->setOrdre(1)->setTitre('Intro'));
        $template->publish();

        $this->expectException(\LogicException::class);
        $template->publish();
    }

    public function testArchiveDraftThrowsException(): void
    {
        $template = (new PortfolioTemplate())->setNom('Stage BUT2');

        $this->expectException(\LogicException::class);
        $template->archive();
    }

    public function testArchiveAlreadyArchivedThrowsException(): void
    {
        $template = (new PortfolioTemplate())->setNom('Stage BUT2');
        $template->addSection((new TemplateSection())->setOrdre(1)->setTitre('Intro'));
        $template->publish();
        $template->archive();

        $this->expectException(\LogicException::class);
        $template->archive();
    }

    public function testPublishArchivedThrowsException(): void
    {
        $template = (new PortfolioTemplate())->setNom('Stage BUT2');
        $template->addSection((new TemplateSection())->setOrdre(1)->setTitre('Intro'));
        $template->publish();
        $template->archive();

        $this->expectException(\LogicException::class);
        $template->publish();
    }

    public function testGetOrderedSectionsSortsByOrdre(): void
    {
        $template = new PortfolioTemplate();
        $s3 = (new TemplateSection())->setOrdre(3)->setTitre('Bilan');
        $s1 = (new TemplateSection())->setOrdre(1)->setTitre('Contexte');
        $s2 = (new TemplateSection())->setOrdre(2)->setTitre('Missions');

        $template->addSection($s3);
        $template->addSection($s1);
        $template->addSection($s2);

        $ordered = $template->getOrderedSections();
        $this->assertSame(['Contexte', 'Missions', 'Bilan'], array_map(
            static fn (TemplateSection $s): ?string => $s->getTitre(),
            $ordered
        ));
    }

    public function testGetOrderedSectionsSortsEqualOrderByIdAndNullLast(): void
    {
        $template = new PortfolioTemplate();
        $sNull = (new TemplateSection())->setOrdre(null)->setTitre('Sans ordre');
        $s20 = (new TemplateSection())->setOrdre(1)->setTitre('Deuxième');
        $s10 = (new TemplateSection())->setOrdre(1)->setTitre('Premier');

        (new \ReflectionProperty(TemplateSection::class, 'id'))->setValue($s20, 20);
        (new \ReflectionProperty(TemplateSection::class, 'id'))->setValue($s10, 10);

        $template->addSection($sNull);
        $template->addSection($s20);
        $template->addSection($s10);

        $ordered = $template->getOrderedSections();
        $this->assertSame(['Premier', 'Deuxième', 'Sans ordre'], array_map(
            static fn (TemplateSection $s): ?string => $s->getTitre(),
            $ordered
        ));
    }

    public function testValidateCoherenceAcceptsConsistentTemplate(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $dept = (new Departement())->setId(1)->setLibelle('INFO');
        $ref = (new ApcReferentiel())->setId(10)->setLibelle('PN INFO')->setDepartement($dept);
        $parcours = (new ApcParcours())->setId(20)->setLibelle('Réalisation')->setApcReferentiel($ref);
        $diplome = (new Diplome())->setId(30)->setLibelle('BUT INFO');
        $diplome->setDepartement($dept);
        $annee = (new Annee())->setId(40)->setLibelle('BUT2')->setDiplome($diplome);
        $comp = (new Competence())->setId(50)->setLibelle('Réaliser')->setReferentiel($ref);
        $niveau = (new ApcNiveau())->setId(60)->setLibelle('Niveau 2')->setCompetences($comp);

        $section = (new TemplateSection())
            ->setOrdre(1)
            ->setTitre('Introduction')
            ->addCompetenceCible($niveau);

        $template = (new PortfolioTemplate())
            ->setNom('Portfolio cohérent')
            ->setDepartement($dept)
            ->setApcReferentiel($ref)
            ->setApcParcours($parcours)
            ->setAnnee($annee)
            ->addCompetenceCible($niveau)
            ->addSection($section);
        $template->publish();

        $violations = $validator->validate($template);
        $this->assertCount(0, $violations);
    }

    public function testValidateCoherenceRejectsPublishedWithoutSectionsAndLengthLimits(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $template = (new PortfolioTemplate())
            ->setNom(str_repeat('a', 101))
            ->setStatut(PortfolioTemplateStatusEnum::PUBLIE);

        $violations = $validator->validate($template);
        $paths = array_map(static fn ($v): string => $v->getPropertyPath(), iterator_to_array($violations));

        $this->assertContains('nom', $paths);
        $this->assertContains('sections', $paths);

        $section = (new TemplateSection())
            ->setOrdre(null)
            ->setTitre(str_repeat('b', 101));
        $sectionViolations = $validator->validate($section);
        $sectionPaths = array_map(
            static fn ($v): string => $v->getPropertyPath(),
            iterator_to_array($sectionViolations)
        );

        $this->assertContains('ordre', $sectionPaths);
        $this->assertContains('titre', $sectionPaths);
    }

    public function testValidateCoherenceRejectsCrossDepartmentAndMismatchedReferentiel(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $deptInfo = (new Departement())->setId(1)->setLibelle('INFO');
        $deptGea = (new Departement())->setId(2)->setLibelle('GEA');

        $refInfo1 = (new ApcReferentiel())->setId(10)->setLibelle('PN INFO 2021')->setDepartement($deptInfo);
        $refInfo2 = (new ApcReferentiel())->setId(11)->setLibelle('PN INFO 2023')->setDepartement($deptInfo);
        $refGea = (new ApcReferentiel())->setId(12)->setLibelle('PN GEA')->setDepartement($deptGea);

        $parcoursGea = (new ApcParcours())->setId(20)->setLibelle('Parcours GEA')->setApcReferentiel($refGea);
        $parcoursOtherRef = (new ApcParcours())->setId(21)->setLibelle('Parcours INFO 2')->setApcReferentiel($refInfo2);

        $diplomeGea = (new Diplome())->setId(30)->setLibelle('BUT GEA');
        $diplomeGea->setDepartement($deptGea);
        $anneeGea = (new Annee())->setId(40)->setLibelle('BUT1')->setDiplome($diplomeGea);

        $compGea = (new Competence())->setId(50)->setLibelle('Comp GEA')->setReferentiel($refGea);
        $nivGea = (new ApcNiveau())->setId(60)->setLibelle('Niv GEA')->setCompetences($compGea);

        $compInfo2 = (new Competence())->setId(51)->setLibelle('Comp INFO 2')->setReferentiel($refInfo2);
        $nivInfo2 = (new ApcNiveau())->setId(61)->setLibelle('Niv INFO 2')->setCompetences($compInfo2);

        // Cas 1 : référentiel, parcours, année et compétences hors département
        $section1 = (new TemplateSection())
            ->setOrdre(1)
            ->setTitre('Section 1')
            ->addCompetenceCible($nivGea);
        $template1 = (new PortfolioTemplate())
            ->setNom('Modèle incohérent dept')
            ->setDepartement($deptInfo)
            ->setApcReferentiel($refGea)
            ->setApcParcours($parcoursGea)
            ->setAnnee($anneeGea)
            ->addCompetenceCible($nivGea)
            ->addSection($section1);

        $paths1 = array_map(
            static fn ($v): string => $v->getPropertyPath(),
            iterator_to_array($validator->validate($template1))
        );
        $this->assertContains('apcReferentiel', $paths1);
        $this->assertContains('apcParcours', $paths1);
        $this->assertContains('annee', $paths1);
        $this->assertContains('competencesCibles', $paths1);
        $this->assertContains('sections[0].competencesCibles', $paths1);

        // Cas 2 : même département, mais parcours et compétences d'un autre référentiel PN
        $section2 = (new TemplateSection())
            ->setOrdre(1)
            ->setTitre('Section 1')
            ->addCompetenceCible($nivInfo2);
        $template2 = (new PortfolioTemplate())
            ->setNom('Modèle incohérent PN')
            ->setDepartement($deptInfo)
            ->setApcReferentiel($refInfo1)
            ->setApcParcours($parcoursOtherRef)
            ->addCompetenceCible($nivInfo2)
            ->addSection($section2);

        $paths2 = array_map(
            static fn ($v): string => $v->getPropertyPath(),
            iterator_to_array($validator->validate($template2))
        );
        $this->assertContains('apcParcours', $paths2);
        $this->assertContains('competencesCibles', $paths2);
        $this->assertContains('sections[0].competencesCibles', $paths2);
    }
}
