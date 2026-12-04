<?php

namespace App\Entity;

use App\Enum\EvaluationGrilleStatutEnum;
use App\Repository\EvaluationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EvaluationRepository::class)]
class Evaluation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Portfolio $portfolio = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Etudiant $etudiant = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Enseignant $enseignant = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Departement $departement = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?GrilleEvaluation $grilleEvaluation = null;

    #[ORM\Column(enumType: EvaluationGrilleStatutEnum::class)]
    private EvaluationGrilleStatutEnum $statut = EvaluationGrilleStatutEnum::EN_COURS;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaireGeneral = null;

    /**
     * Réponses en cours d'édition :
     * [critereId => ['niveauId' => int|null, 'commentaire' => string|null]]
     *
     * @var array<int|string, array{niveauId: ?int, commentaire: ?string}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $reponses = [];

    /**
     * Copie immuable figée lors du passage au statut VALIDEE.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $snapshotGrille = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateModification;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateValidation = null;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->dateCreation = $now;
        $this->dateModification = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPortfolio(): ?Portfolio
    {
        return $this->portfolio;
    }

    public function setPortfolio(?Portfolio $portfolio): static
    {
        $this->portfolio = $portfolio;

        return $this;
    }

    public function getEtudiant(): ?Etudiant
    {
        return $this->etudiant;
    }

    public function setEtudiant(?Etudiant $etudiant): static
    {
        $this->etudiant = $etudiant;

        return $this;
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

    public function getDepartement(): ?Departement
    {
        return $this->departement;
    }

    public function setDepartement(?Departement $departement): static
    {
        $this->departement = $departement;

        return $this;
    }

    public function getGrilleEvaluation(): ?GrilleEvaluation
    {
        return $this->grilleEvaluation;
    }

    public function setGrilleEvaluation(?GrilleEvaluation $grilleEvaluation): static
    {
        $this->grilleEvaluation = $grilleEvaluation;

        return $this;
    }

    public function getStatut(): EvaluationGrilleStatutEnum
    {
        return $this->statut;
    }

    public function setStatut(EvaluationGrilleStatutEnum $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function isValidee(): bool
    {
        return $this->statut === EvaluationGrilleStatutEnum::VALIDEE;
    }

    public function getCommentaireGeneral(): ?string
    {
        return $this->commentaireGeneral;
    }

    public function setCommentaireGeneral(?string $commentaireGeneral): static
    {
        $this->commentaireGeneral = $commentaireGeneral;

        return $this;
    }

    /**
     * @return array<int|string, array{niveauId: ?int, commentaire: ?string}>
     */
    public function getReponses(): array
    {
        return $this->reponses;
    }

    /**
     * @param array<int|string, array{niveauId: ?int, commentaire: ?string}> $reponses
     */
    public function setReponses(array $reponses): static
    {
        $this->reponses = $reponses;

        return $this;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSnapshotGrille(): ?array
    {
        return $this->snapshotGrille;
    }

    /**
     * @param array<string, mixed>|null $snapshotGrille
     */
    public function setSnapshotGrille(?array $snapshotGrille): static
    {
        $this->snapshotGrille = $snapshotGrille;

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

    public function getDateValidation(): ?\DateTimeImmutable
    {
        return $this->dateValidation;
    }

    public function setDateValidation(?\DateTimeImmutable $dateValidation): static
    {
        $this->dateValidation = $dateValidation;

        return $this;
    }
}