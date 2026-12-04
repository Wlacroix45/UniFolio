<?php

namespace App\Twig\Components;

use App\Controller\BaseController;
use App\Entity\Portfolio;
use App\Enum\EvaluationStatutEnum;
use App\Repository\PortfolioRepository;
use App\Security\Voter\DepartementVoter;
use App\Service\EvaluationPortfolio;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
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

    private ?Portfolio $portfolio = null;

    public function __construct(
        private readonly PortfolioRepository $portfolioRepository,
        private readonly EvaluationPortfolio $evaluation,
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

    public function getStatut(): EvaluationStatutEnum
    {
        return $this->evaluation->getStatut($this->getPortfolio());
    }

    public function getNombreCompetences(): int
    {
        return count($this->evaluation->getValidations($this->getPortfolio()));
    }

    public function getNombreEvaluees(): int
    {
        return count(array_filter(
            $this->evaluation->getValidations($this->getPortfolio()),
            static fn ($validation) => (int) $validation->isEtat() !== 0
        ));
    }

    public function isPeutEvaluer(): bool
    {
        return $this->isGranted(DepartementVoter::EVALUATE, $this->getPortfolio());
    }
}
