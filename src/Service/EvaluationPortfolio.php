<?php

namespace App\Service;

use App\Entity\Portfolio;
use App\Enum\EvaluationStatutEnum;

class EvaluationPortfolio
{
    public const NIVEAUX = [
        0 => 'Non évaluée',
        1 => 'Non acquis',
        2 => 'En cours',
        3 => 'Acquis',
    ];

    public function getParties(Portfolio $portfolio): array
    {
        $ordrePages = $portfolio->getOrdrePages()->toArray();
        usort($ordrePages, static fn ($a, $b) => $a->getOrdre() <=> $b->getOrdre());

        $parties = [];
        foreach ($ordrePages as $ordrePage) {
            $page = $ordrePage->getPage();
            if ($page === null) {
                continue;
            }

            $ordreTraces = $page->getOrdreTraces()->toArray();
            usort($ordreTraces, static fn ($a, $b) => $a->getOrdre() <=> $b->getOrdre());

            $traces = [];
            foreach ($ordreTraces as $ordreTrace) {
                if ($ordreTrace->getTrace() !== null) {
                    $traces[] = $ordreTrace->getTrace();
                }
            }

            $parties[] = ['page' => $page, 'traces' => $traces];
        }

        return $parties;
    }

    public function getValidations(Portfolio $portfolio): array
    {
        $validations = [];
        foreach ($this->getParties($portfolio) as $partie) {
            foreach ($partie['traces'] as $trace) {
                foreach ($trace->getValidations() as $validation) {
                    $validations[(int) $validation->getId()] = $validation;
                }
            }
        }

        return $validations;
    }


    public function getStatut(Portfolio $portfolio): EvaluationStatutEnum
    {
        $validations = $this->getValidations($portfolio);
        $evaluees = count(array_filter($validations, static fn ($v) => (int) $v->isEtat() !== 0));

        if ($evaluees === 0) {
            return EvaluationStatutEnum::A_EVALUER;
        }

        return $evaluees === count($validations) ? EvaluationStatutEnum::EVALUE : EvaluationStatutEnum::EN_COURS;
    }
}
