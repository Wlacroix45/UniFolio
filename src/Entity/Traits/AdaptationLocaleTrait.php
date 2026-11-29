<?php

namespace App\Entity\Traits;

use App\Entity\Users;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

trait AdaptationLocaleTrait
{
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $libelleLocal = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $descriptionLocale = null;

    #[ORM\ManyToOne(targetEntity: Users::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Users $adaptationAuteur = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $adaptationModifieeLe = null;

    public function getLibelleLocal(): ?string
    {
        return $this->libelleLocal;
    }

    public function setLibelleLocal(?string $libelleLocal): self
    {
        $this->libelleLocal = $libelleLocal;

        return $this;
    }

    public function getDescriptionLocale(): ?string
    {
        return $this->descriptionLocale;
    }

    public function setDescriptionLocale(?string $descriptionLocale): self
    {
        $this->descriptionLocale = $descriptionLocale;

        return $this;
    }

    public function getAdaptationAuteur(): ?Users
    {
        return $this->adaptationAuteur;
    }

    public function setAdaptationAuteur(?Users $adaptationAuteur): self
    {
        $this->adaptationAuteur = $adaptationAuteur;

        return $this;
    }

    public function getAdaptationModifieeLe(): ?\DateTimeImmutable
    {
        return $this->adaptationModifieeLe;
    }

    public function setAdaptationModifieeLe(?\DateTimeImmutable $adaptationModifieeLe): self
    {
        $this->adaptationModifieeLe = $adaptationModifieeLe;

        return $this;
    }

    public function getLibelleAffiche(): ?string
    {
        return null === $this->libelleLocal || '' === trim($this->libelleLocal)
            ? $this->getLibelle()
            : $this->libelleLocal;
    }

    public function reinitialiserAdaptation(): self
    {
        $this->libelleLocal = null;
        $this->descriptionLocale = null;
        $this->adaptationAuteur = null;
        $this->adaptationModifieeLe = null;

        return $this;
    }
}
