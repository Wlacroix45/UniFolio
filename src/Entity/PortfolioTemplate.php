<?php

namespace App\Entity;

use App\Enum\PortfolioTemplateStatusEnum;
use App\Repository\PortfolioTemplateRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: PortfolioTemplateRepository::class)]
class PortfolioTemplate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Veuillez saisir un nom de modèle.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom du modèle ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $nom = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\ManyToOne(targetEntity: Departement::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Departement $departement = null;

    #[ORM\ManyToOne(targetEntity: ApcReferentiel::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ApcReferentiel $apcReferentiel = null;

    #[ORM\ManyToOne(targetEntity: Annee::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Annee $annee = null;

    #[ORM\ManyToOne(targetEntity: ApcParcours::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ApcParcours $apcParcours = null;

    /**
     * @var Collection<int, ApcNiveau>
     */
    #[ORM\ManyToMany(targetEntity: ApcNiveau::class)]
    #[ORM\JoinTable(name: 'portfolio_template_apc_niveau')]
    private Collection $competencesCibles;

    #[ORM\Column(length: 30, enumType: PortfolioTemplateStatusEnum::class)]
    private PortfolioTemplateStatusEnum $statut = PortfolioTemplateStatusEnum::BROUILLON;

    #[ORM\ManyToOne(targetEntity: Enseignant::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Enseignant $enseignant = null;

    /**
     * @var Collection<int, TemplateSection>
     */
    #[ORM\OneToMany(
        mappedBy: 'portfolioTemplate',
        targetEntity: TemplateSection::class,
        cascade: ['persist', 'remove'],
        orphanRemoval: true
    )]
    #[ORM\OrderBy(['ordre' => 'ASC'])]
    #[Assert\Valid]
    private Collection $sections;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->competencesCibles = new ArrayCollection();
        $this->sections = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return $this->nom ?? '';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): static
    {
        $this->nom = $nom;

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

    public function getDepartement(): ?Departement
    {
        return $this->departement;
    }

    public function setDepartement(?Departement $departement): static
    {
        $this->departement = $departement;

        return $this;
    }

    public function getApcReferentiel(): ?ApcReferentiel
    {
        return $this->apcReferentiel;
    }

    public function setApcReferentiel(?ApcReferentiel $apcReferentiel): static
    {
        $this->apcReferentiel = $apcReferentiel;

        return $this;
    }

    public function getAnnee(): ?Annee
    {
        return $this->annee;
    }

    public function setAnnee(?Annee $annee): static
    {
        $this->annee = $annee;

        return $this;
    }

    public function getApcParcours(): ?ApcParcours
    {
        return $this->apcParcours;
    }

    public function setApcParcours(?ApcParcours $apcParcours): static
    {
        $this->apcParcours = $apcParcours;

        return $this;
    }

    /**
     * @return Collection<int, ApcNiveau>
     */
    public function getCompetencesCibles(): Collection
    {
        return $this->competencesCibles;
    }

    public function addCompetenceCible(ApcNiveau $niveau): static
    {
        if (!$this->competencesCibles->contains($niveau)) {
            $this->competencesCibles->add($niveau);
        }

        return $this;
    }

    public function removeCompetenceCible(ApcNiveau $niveau): static
    {
        $this->competencesCibles->removeElement($niveau);

        return $this;
    }

    // Alias requis par Symfony PropertyAccess sur le pluriel français "competencesCibles"
    public function addCompetencesCible(ApcNiveau $niveau): static
    {
        return $this->addCompetenceCible($niveau);
    }

    public function removeCompetencesCible(ApcNiveau $niveau): static
    {
        return $this->removeCompetenceCible($niveau);
    }

    public function getStatut(): PortfolioTemplateStatusEnum
    {
        return $this->statut;
    }

    public function setStatut(PortfolioTemplateStatusEnum $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function isDraft(): bool
    {
        return PortfolioTemplateStatusEnum::BROUILLON === $this->statut;
    }

    public function isPublished(): bool
    {
        return PortfolioTemplateStatusEnum::PUBLIE === $this->statut;
    }

    public function isArchived(): bool
    {
        return PortfolioTemplateStatusEnum::ARCHIVE === $this->statut;
    }

    public function publish(): static
    {
        if (!$this->isDraft()) {
            throw new \LogicException('Seul un modèle en brouillon peut être publié.');
        }

        if ($this->sections->isEmpty()) {
            throw new \LogicException('Un modèle doit contenir au moins une section avant d\'être publié.');
        }

        $this->statut = PortfolioTemplateStatusEnum::PUBLIE;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function archive(): static
    {
        if (!$this->isPublished()) {
            throw new \LogicException('Seul un modèle publié peut être archivé.');
        }

        $this->statut = PortfolioTemplateStatusEnum::ARCHIVE;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    #[Assert\Callback]
    public function validateCoherence(ExecutionContextInterface $context): void
    {
        if ($this->isPublished() && $this->sections->isEmpty()) {
            $context->buildViolation('Un modèle publié doit conserver au moins une section.')
                ->atPath('sections')
                ->addViolation();
        }

        if (
            null !== $this->departement
            && null !== $this->apcReferentiel
            && !$this->isSameDepartement($this->apcReferentiel->getDepartement(), $this->departement)
        ) {
            $context->buildViolation('Le référentiel sélectionné n\'appartient pas au département du modèle.')
                ->atPath('apcReferentiel')
                ->addViolation();
        }

        if (null !== $this->apcParcours) {
            $parcoursRef = $this->apcParcours->getApcReferentiel();
            if (
                null !== $this->departement
                && !$this->isSameDepartement($parcoursRef?->getDepartement(), $this->departement)
            ) {
                $context->buildViolation('Le parcours sélectionné n\'appartient pas au département du modèle.')
                    ->atPath('apcParcours')
                    ->addViolation();
            } elseif (
                null !== $this->apcReferentiel
                && !$this->isSameReferentiel($parcoursRef, $this->apcReferentiel)
            ) {
                $context->buildViolation('Le parcours sélectionné ne correspond pas au référentiel (PN) choisi.')
                    ->atPath('apcParcours')
                    ->addViolation();
            }
        }

        if (null !== $this->annee && null !== $this->departement) {
            $anneeDept = $this->annee->getDiplome()?->getDepartement();
            if (!$this->isSameDepartement($anneeDept, $this->departement)) {
                $context->buildViolation('L\'année sélectionnée n\'appartient pas au département du modèle.')
                    ->atPath('annee')
                    ->addViolation();
            }
        }

        $invalidCompetenceDept = false;
        $invalidCompetenceRef = false;
        foreach ($this->competencesCibles as $niveau) {
            $niveauRef = $niveau->getCompetences()?->getReferentiel();
            if (
                null !== $this->departement
                && !$this->isSameDepartement($niveauRef?->getDepartement(), $this->departement)
            ) {
                $invalidCompetenceDept = true;
            } elseif (
                null !== $this->apcReferentiel
                && !$this->isSameReferentiel($niveauRef, $this->apcReferentiel)
            ) {
                $invalidCompetenceRef = true;
            }
        }
        if ($invalidCompetenceDept) {
            $context->buildViolation(
                'Toutes les compétences ciblées doivent appartenir au département du modèle.'
            )
                ->atPath('competencesCibles')
                ->addViolation();
        }
        if ($invalidCompetenceRef) {
            $context->buildViolation(
                'Toutes les compétences ciblées doivent appartenir au référentiel (PN) sélectionné.'
            )
                ->atPath('competencesCibles')
                ->addViolation();
        }

        foreach ($this->sections as $index => $section) {
            $invalidSectionDept = false;
            $invalidSectionRef = false;
            foreach ($section->getCompetencesCibles() as $niveau) {
                $niveauRef = $niveau->getCompetences()?->getReferentiel();
                if (
                    null !== $this->departement
                    && !$this->isSameDepartement($niveauRef?->getDepartement(), $this->departement)
                ) {
                    $invalidSectionDept = true;
                } elseif (
                    null !== $this->apcReferentiel
                    && !$this->isSameReferentiel($niveauRef, $this->apcReferentiel)
                ) {
                    $invalidSectionRef = true;
                }
            }
            $sectionPath = sprintf('sections[%s].competencesCibles', (string) $index);
            if ($invalidSectionDept) {
                $context->buildViolation(
                    'Les compétences ciblées de la section doivent appartenir au département du modèle.'
                )
                    ->atPath($sectionPath)
                    ->addViolation();
            }
            if ($invalidSectionRef) {
                $context->buildViolation(
                    'Les compétences ciblées de la section doivent appartenir au référentiel (PN) sélectionné.'
                )
                    ->atPath($sectionPath)
                    ->addViolation();
            }
        }
    }

    public function getEnseignant(): ?Enseignant
    {
        return $this->enseignant;
    }

    public function setEnseignant(?Enseignant $enseignant): static
    {
        $this->enseignant = $enseignant;

        return $this;
    }

    /**
     * @return Collection<int, TemplateSection>
     */
    public function getSections(): Collection
    {
        return $this->sections;
    }

    /**
     * @return list<TemplateSection>
     */
    public function getOrderedSections(): array
    {
        $sections = $this->sections->toArray();
        usort($sections, static function (TemplateSection $a, TemplateSection $b): int {
            $ordreA = $a->getOrdre() ?? PHP_INT_MAX;
            $ordreB = $b->getOrdre() ?? PHP_INT_MAX;
            if ($ordreA !== $ordreB) {
                return $ordreA <=> $ordreB;
            }

            return ($a->getId() ?? 0) <=> ($b->getId() ?? 0);
        });

        return array_values($sections);
    }

    public function addSection(TemplateSection $section): static
    {
        if (!$this->sections->contains($section)) {
            $this->sections->add($section);
            $section->setPortfolioTemplate($this);
        }

        return $this;
    }

    public function removeSection(TemplateSection $section): static
    {
        if ($this->sections->removeElement($section)) {
            if ($this === $section->getPortfolioTemplate()) {
                $section->setPortfolioTemplate(null);
            }
        }

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    private function isSameDepartement(?Departement $a, ?Departement $b): bool
    {
        if (null === $a || null === $b) {
            return false;
        }

        if ($a === $b) {
            return true;
        }

        return null !== $a->getId() && $a->getId() === $b->getId();
    }

    private function isSameReferentiel(?ApcReferentiel $a, ?ApcReferentiel $b): bool
    {
        if (null === $a || null === $b) {
            return false;
        }

        if ($a === $b) {
            return true;
        }

        return null !== $a->getId() && $a->getId() === $b->getId();
    }
}
