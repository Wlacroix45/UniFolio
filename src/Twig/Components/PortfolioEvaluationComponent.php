<?php

namespace App\Twig\Components;

use App\Controller\BaseController;
use App\Entity\Commentaire;
use App\Entity\Portfolio;
use App\Entity\Validation;
use App\Event\CommentaireEvent;
use App\Event\EvaluationEvent;
use App\Repository\PortfolioRepository;
use App\Security\Voter\DepartementVoter;
use App\Service\EvaluationPortfolio;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\PostMount;


#[AsLiveComponent('PortfolioEvaluationComponent')]
final class PortfolioEvaluationComponent extends BaseController
{
    use DefaultActionTrait;

    #[LiveProp]
    public int $portfolioId = 0;

    #[LiveProp]
    public int $ouvert = 0;

    #[LiveProp(writable: true)]
    public array $notes = [];

    #[LiveProp(writable: true)]
    public string $appreciation = '';

    #[LiveProp(writable: true)]
    public bool $appreciationVisible = false;

    public ?string $succes = null;
    public ?string $erreur = null;

    private ?Portfolio $portfolio = null;

    public function __construct(
        private readonly PortfolioRepository $portfolioRepository,
        private readonly EvaluationPortfolio $evaluation,
        private readonly EntityManagerInterface $entityManager,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function mount(int $portfolioId): void
    {
        $this->portfolioId = $portfolioId;
    }

    #[PostMount]
    #[PostHydrate]
    public function controlerAcces(): void
    {
        $this->denyAccessUnlessGranted(DepartementVoter::VIEW, $this->getPortfolio());
    }

    #[LiveAction]
    public function ouvrir(#[LiveArg] int $id): void
    {
        $this->ouvert = $this->ouvert === $id ? 0 : $id;
    }

    #[LiveAction]
    public function noter(#[LiveArg] int $validation, #[LiveArg] int $niveau): void
    {
        $cible = $this->validationEvaluable($validation);
        if ($cible === null) {
            return;
        }
        if (!isset(EvaluationPortfolio::NIVEAUX[$niveau])) {
            $this->erreur = 'Niveau d\'évaluation inconnu.';

            return;
        }

        if ((int) $cible->isEtat() !== $niveau) {
            $cible->setEtat($niveau);
            $cible->setEnseignant($this->dataUserSession->getEnseignant());
            $cible->setDateCreation($cible->getDateCreation() ?? new \DateTime());
            $cible->setDateModification(new \DateTime());
            $this->entityManager->flush();

            if ($cible->getTrace()?->getBibliotheque()?->getEtudiant() !== null) {
                $this->eventDispatcher->dispatch(new EvaluationEvent($cible), EvaluationEvent::EVALUATED);
            }
        }

        $this->succes = 'Niveau enregistré.';
    }

    #[LiveAction]
    public function commenter(#[LiveArg] int $validation): void
    {
        $cible = $this->validationEvaluable($validation);
        if ($cible === null) {
            return;
        }

        $cle = 'v' . $validation;
        $contenu = trim((string) ($this->notes[$cle] ?? ''));
        if ($contenu === '') {
            $this->erreur = 'Saisissez une appréciation avant de l\'enregistrer.';

            return;
        }

        $competence = $cible->getApcNiveau()?->getCompetences()?->getNomCourt();
        $commentaire = (new Commentaire())
            ->setContenu(($competence ? $competence . ' : ' : '') . $contenu)
            ->setVisibilite(false)
            ->setEnseignant($this->dataUserSession->getEnseignant())
            ->setTrace($cible->getTrace())
            ->setDateCreation(new \DateTime())
            ->setDateModification(new \DateTime());
        $this->entityManager->persist($commentaire);
        $this->entityManager->flush();

        unset($this->notes[$cle]);
        $this->succes = 'Appréciation enregistrée sur la trace (privée).';
    }

    #[LiveAction]
    public function publier(): void
    {
        $portfolio = $this->getPortfolio();
        $this->denyAccessUnlessGranted(DepartementVoter::EVALUATE, $portfolio);

        $contenu = trim($this->appreciation);
        if ($contenu === '') {
            $this->erreur = 'Saisissez une appréciation avant de la publier.';

            return;
        }

        $commentaire = (new Commentaire())
            ->setContenu($contenu)
            ->setVisibilite($this->appreciationVisible)
            ->setEnseignant($this->dataUserSession->getEnseignant())
            ->setPortfolio($portfolio)
            ->setDateCreation(new \DateTime())
            ->setDateModification(new \DateTime());
        $portfolio->addCommentaire($commentaire);
        $this->entityManager->persist($commentaire);
        $this->entityManager->flush();

        if ($this->appreciationVisible) {
            $this->eventDispatcher->dispatch(new CommentaireEvent($commentaire), CommentaireEvent::COMMENTED);
        }

        $this->appreciation = '';
        $this->appreciationVisible = false;
        $this->succes = 'Appréciation globale publiée.';
    }

    public function getPortfolio(): Portfolio
    {
        $this->portfolio ??= $this->portfolioRepository->find($this->portfolioId);
        if ($this->portfolio === null || !$this->portfolio->isVisibilite()) {
            throw $this->createNotFoundException('Portfolio introuvable.');
        }

        return $this->portfolio;
    }

    public function getParties(): array
    {
        return $this->evaluation->getParties($this->getPortfolio());
    }

    public function getNiveaux(): array
    {
        return EvaluationPortfolio::NIVEAUX;
    }

    public function getNombreCompetences(): int
    {
        return count($this->evaluation->getValidations($this->getPortfolio()));
    }

    public function getNombreEvaluees(): int
    {
        return count(array_filter(
            $this->evaluation->getValidations($this->getPortfolio()),
            static fn (Validation $validation) => (int) $validation->isEtat() !== 0
        ));
    }

    public function isPeutEvaluer(): bool
    {
        return $this->isGranted(DepartementVoter::EVALUATE, $this->getPortfolio());
    }

    private function validationEvaluable(int $id): ?Validation
    {
        $portfolio = $this->getPortfolio();
        $this->denyAccessUnlessGranted(DepartementVoter::EVALUATE, $portfolio);

        $validation = $this->evaluation->getValidations($portfolio)[$id] ?? null;
        if ($validation === null) {
            $this->erreur = 'Cette compétence n\'appartient pas à ce portfolio. Rechargez la page.';
        }

        return $validation;
    }
}
