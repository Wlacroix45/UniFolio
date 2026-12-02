<?php

namespace App\Entity;

use App\Enum\GrilleVisibiliteEnum;
use App\Repository\GrilleEvaluationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GrilleEvaluationRepository::class)]
class GrilleEvaluation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $titre = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(enumType: GrilleVisibiliteEnum::class)]
    private GrilleVisibiliteEnum $visibilite = GrilleVisibiliteEnum::PRIVEE;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Departement $departement = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Enseignant $auteur = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateModification;

    /**
     * @var Collection<int, GrilleCritere>
     */
    #[ORM\OneToMany(mappedBy: 'grille', targetEntity: GrilleCritere::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['ordre' => 'ASC', 'id' => 'ASC'])]
    private Collection $criteres;

    /**
     * @var Collection<int, GrilleNiveau>
     */
    #[ORM\OneToMany(mappedBy: 'grille', targetEntity: GrilleNiveau::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['ordre' => 'ASC', 'id' => 'ASC'])]
    private Collection $niveaux;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->dateCreation = $now;
        $this->dateModification = $now;
        $this->criteres = new ArrayCollection();
        $this->niveaux = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = $titre;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getVisibilite(): GrilleVisibiliteEnum
    {
        return $this->visibilite;
    }

    public function setVisibilite(GrilleVisibiliteEnum $visibilite): static
    {
        $this->visibilite = $visibilite;

        return $this;
    }

    public function isPublique(): bool
    {
        return $this->visibilite === GrilleVisibiliteEnum::PUBLIQUE;
    }

    public function getDepartement(): ?Departement
    {
        return $this->departement;
    }

    public function setDepartement(?Departement $departement): static
    {
        $this->departement = $departement;

        return $this;
    }

    public function getAuteur(): ?Enseignant
    {
        return $this->auteur;
    }

    public function setAuteur(?Enseignant $auteur): static
    {
        $this->auteur = $auteur;

        return $this;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function setDateCreation(\DateTimeImmutable $dateCreation): static
    {
        $this->dateCreation = $dateCreation;

        return $this;
    }

    public function getDateModification(): \DateTimeImmutable
    {
        return $this->dateModification;
    }

    public function setDateModification(\DateTimeImmutable $dateModification): static
    {
        $this->dateModification = $dateModification;

        return $this;
    }

    public function touch(): static
    {
        $this->dateModification = new \DateTimeImmutable();

        return $this;
    }

    /**
     * @return Collection<int, GrilleCritere>
     */
    public function getCriteres(): Collection
    {
        return $this->criteres;
    }

    public function addCritere(GrilleCritere $critere): static
    {
        if (!$this->criteres->contains($critere)) {
            $this->criteres->add($critere);
            $critere->setGrille($this);
        }

        return $this;
    }

    public function removeCritere(GrilleCritere $critere): static
    {
        if ($this->criteres->removeElement($critere)) {
            if ($critere->getGrille() === $this) {
                $critere->setGrille(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, GrilleNiveau>
     */
    public function getNiveaux(): Collection
    {
        return $this->niveaux;
    }

    public function addNiveau(GrilleNiveau $niveau): static
    {
        if (!$this->niveaux->contains($niveau)) {
            $this->niveaux->add($niveau);
            $niveau->setGrille($this);
        }

        return $this;
    }

    public function removeNiveau(GrilleNiveau $niveau): static
    {
        if ($this->niveaux->removeElement($niveau)) {
            if ($niveau->getGrille() === $this) {
                $niveau->setGrille(null);
            }
        }

        return $this;
    }
}