<?php

namespace App\Tests\Service;

use App\Entity\OrdrePage;
use App\Entity\OrdreTrace;
use App\Entity\Page;
use App\Entity\Portfolio;
use App\Entity\Trace;
use App\Entity\Validation;
use App\Enum\EvaluationStatutEnum;
use App\Service\EvaluationPortfolio;
use PHPUnit\Framework\TestCase;

class EvaluationPortfolioTest extends TestCase
{
    private EvaluationPortfolio $service;

    protected function setUp(): void
    {
        $this->service = new EvaluationPortfolio();
    }

    /** @return array{Portfolio, Validation, Validation} */
    private function creerPortfolio(int $etat1 = 0, int $etat2 = 0): array
    {
        $trace = new Trace();
        $validations = [];
        foreach ([11 => $etat1, 12 => $etat2] as $id => $etat) {
            $validation = (new Validation())->setEtat($etat);
            (new \ReflectionProperty(Validation::class, 'id'))->setValue($validation, $id);
            $trace->addValidation($validation);
            $validations[] = $validation;
        }
        $page = (new Page())->addOrdreTrace((new OrdreTrace())->setTrace($trace)->setOrdre(1));
        $portfolio = (new Portfolio())->addOrdrePage((new OrdrePage())->setPage($page)->setOrdre(1));

        return [$portfolio, ...$validations];
    }

    public function testAucuneValidationEvalueeEstAEvaluer(): void
    {
        [$portfolio] = $this->creerPortfolio(0, 0);

        $this->assertSame(EvaluationStatutEnum::A_EVALUER, $this->service->getStatut($portfolio));
    }

    public function testUneEvaluationPartielleEstEnCours(): void
    {
        [$portfolio] = $this->creerPortfolio(3, 0);

        $this->assertSame(EvaluationStatutEnum::EN_COURS, $this->service->getStatut($portfolio));
    }

    public function testToutesLesValidationsEvalueesEstEvalue(): void
    {
        [$portfolio] = $this->creerPortfolio(3, 2);

        $this->assertSame(EvaluationStatutEnum::EVALUE, $this->service->getStatut($portfolio));
    }

    public function testUnPortfolioSansCompetenceEstAEvaluer(): void
    {
        $this->assertSame(EvaluationStatutEnum::A_EVALUER, $this->service->getStatut(new Portfolio()));
    }
}
