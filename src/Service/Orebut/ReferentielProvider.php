<?php

namespace App\Service\Orebut;

use App\Exception\ImportException;

interface ReferentielProvider
{
    /**
     * @throws ImportException
     */
    public function recuperer(string $sigle, int $annee): ReferentielData;
}
