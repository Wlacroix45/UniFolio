<?php

namespace App\Service;

use App\Entity\Departement;
use App\Entity\Etudiant;
use App\Entity\OrdrePage;
use App\Entity\Page;
use App\Entity\Portfolio;
use App\Entity\PortfolioTemplate;
use App\Enum\PortfolioTemplateStatusEnum;
use Doctrine\ORM\EntityManagerInterface;

class PortfolioTemplateSnapshotService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Génère un portfolio guidé figé (snapshot) pour un étudiant à partir d'un modèle publié.
     *
     * @throws \DomainException Si le modèle n'est pas publié, ne contient aucune section,
     *                          ou si le département du modèle et celui de l'étudiant ne concordent pas.
     */
    public function createSnapshot(
        PortfolioTemplate $template,
        Etudiant $etudiant,
        bool $flush = true
    ): Portfolio {
        if (PortfolioTemplateStatusEnum::PUBLIE !== $template->getStatut()) {
            throw new \DomainException(
                'Seul un modèle publié peut être utilisé pour démarrer un portfolio guidé.'
            );
        }

        $orderedSections = $template->getOrderedSections();
        if ([] === $orderedSections) {
            throw new \DomainException(
                'Un modèle de portfolio doit contenir au moins une section pour générer un portfolio guidé.'
            );
        }

        $templateDepartement = $template->getDepartement();
        $etudiantDepartement = $etudiant->getSemestre()?->getAnnee()?->getDiplome()?->getDepartement();
        if (
            null === $templateDepartement
            || null === $etudiantDepartement
            || !$this->isSameDepartement($templateDepartement, $etudiantDepartement)
        ) {
            throw new \DomainException(
                'Ce modèle de portfolio n\'appartient pas au département de l\'étudiant.'
            );
        }

        $portfolio = new Portfolio();
        $portfolio->setEtudiant($etudiant);
        $portfolio->setIntitule($template->getNom());
        $portfolio->setDescription($template->getDescription());
        $portfolio->setAnnee($etudiant->getSemestre()?->getAnnee() ?? $template->getAnnee());
        $portfolio->setDateModification(new \DateTime());
        $portfolio->setVisibilite(false);
        $portfolio->setOptSearch(false);
        $portfolio->setIsGuided(true);
        $portfolio->setPortfolioTemplate($template);
        $portfolio->setApcReferentiel($template->getApcReferentiel());
        $portfolio->setSnapshotTemplateNom($template->getNom());

        $position = 1;
        foreach ($orderedSections as $section) {
            $page = new Page();
            $page->setIntitule($section->getTitre());
            $page->setDescription(null);
            $page->setConsigne($section->getConsigne());
            $page->setQuestionReflexivePrompt($section->getQuestionReflexivePrompt());
            $page->setOrdre($position);
            $page->setTemplateSection($section);

            $competences = !$section->getCompetencesCibles()->isEmpty()
                ? $section->getCompetencesCibles()
                : $template->getCompetencesCibles();

            foreach ($competences as $niveau) {
                $page->addCompetenceCible($niveau);
            }

            $portfolio->addPage($page);

            $ordrePage = new OrdrePage();
            $ordrePage->setPortfolio($portfolio);
            $ordrePage->setPage($page);
            $ordrePage->setOrdre($position);
            $portfolio->addOrdrePage($ordrePage);
            $page->setOrdrePage($ordrePage);

            $this->entityManager->persist($page);
            $this->entityManager->persist($ordrePage);
            ++$position;
        }

        $this->entityManager->persist($portfolio);

        if ($flush) {
            $this->entityManager->flush();
        }

        return $portfolio;
    }

    private function isSameDepartement(Departement $a, Departement $b): bool
    {
        if ($a === $b) {
            return true;
        }

        return null !== $a->getId() && $a->getId() === $b->getId();
    }
}
