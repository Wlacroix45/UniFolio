<?php

namespace App\Service\Orebut;

final class RapportSynchro
{
    /** @var list<array{type: string, id: ?int, libelle: ?string}> */
    public array $ajoutes = [];

    /** @var list<array{type: string, id: ?int, libelle: ?string, champs: list<string>}> */
    public array $modifies = [];

    /** @var list<array{type: string, id: ?int, libelle: ?string}> */
    public array $supprimes = [];

    /** @var list<array{type: string, id: ?int, libelle: ?string}> */
    public array $restaures = [];

    /** @var list<array{type: string, id: ?int, libelle: ?string, champ: string, valeur: mixed}> */
    public array $valeursLocalesRemplacees = [];

    /** @var list<array{type: string, source: int, cible: int}> */
    public array $liensAjoutes = [];

    /** @var list<array{type: string, source: int, cible: int}> */
    public array $liensRetires = [];

    /** @var list<array{type: string, source: int, cible: int}> */
    public array $liensIgnores = [];

    public function estVide(): bool
    {
        foreach (get_object_vars($this) as $cle => $liste) {
            if ('liensIgnores' !== $cle && [] !== $liste) {
                return false;
            }
        }

        return true;
    }
}
