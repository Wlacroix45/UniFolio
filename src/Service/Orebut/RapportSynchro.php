<?php

namespace App\Service\Orebut;

final class RapportSynchro
{
    public ?string $departementCree = null;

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
        foreach (get_object_vars($this) as $cle => $valeur) {
            if ('liensIgnores' !== $cle && [] !== $valeur && null !== $valeur) {
                return false;
            }
        }

        return true;
    }

    public function aDetailler(): bool
    {
        return [] !== $this->modifies || [] !== $this->supprimes || [] !== $this->restaures
            || [] !== $this->valeursLocalesRemplacees || [] !== $this->liensRetires;
    }
}
