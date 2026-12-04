<?php

namespace App\Entity;

use App\Repository\GrilleNiveauRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GrilleNiveauRepository::class)]
class GrilleNiveau
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'niveaux')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?GrilleEvaluation $grille = null;

    #[ORM\Column(length: 100)]
    private string $libelle = '';

    #[ORM\Column(nullable: true)]
    private ?int $valeur = null;

    #[ORM\Column]
    private int $ordre = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGrille(): ?GrilleEvaluation
    {
        return $this->grille;
    }

    public function setGrille(?GrilleEvaluation $grille): static
    {
        $this->grille = $grille;

        return $this;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getValeur(): ?int
    {
        return $this->valeur;
    }

    public function setValeur(?int $valeur): static
    {
        $this->valeur = $valeur;

        return $this;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): static
    {
        $this->ordre = $ordre;

        return $this;
    }
}