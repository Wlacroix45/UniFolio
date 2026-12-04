<?php

namespace App\Entity;

use App\Entity\Traits\AdaptationLocaleTrait;
use App\Entity\Traits\OrebutSyncTrait;
use App\Repository\ApcRessourceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ApcRessourceRepository::class)]
class ApcRessource
{
    use AdaptationLocaleTrait;
    use OrebutSyncTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $libelle = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $codeMatiere = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(nullable: true)]
    private ?int $semestreOrdre = null;

    #[ORM\ManyToOne]
    private ?ApcReferentiel $referentiel = null;

    public function __toString(): string
    {
        return $this->libelle ?? '';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function setLibelle(?string $libelle): self
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getCodeMatiere(): ?string
    {
        return $this->codeMatiere;
    }

    public function setCodeMatiere(?string $codeMatiere): self
    {
        $this->codeMatiere = $codeMatiere;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getSemestreOrdre(): ?int
    {
        return $this->semestreOrdre;
    }

    public function setSemestreOrdre(?int $semestreOrdre): self
    {
        $this->semestreOrdre = $semestreOrdre;

        return $this;
    }

    public function getReferentiel(): ?ApcReferentiel
    {
        return $this->referentiel;
    }

    public function setReferentiel(?ApcReferentiel $referentiel): self
    {
        $this->referentiel = $referentiel;

        return $this;
    }
}
