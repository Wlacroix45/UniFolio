<?php

namespace App\Repository;

use App\Entity\Departement;
use App\Entity\Etudiant;
use App\Entity\Evaluation;
use App\Entity\Portfolio;
use App\Enum\EvaluationGrilleStatutEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Evaluation>
 */
class EvaluationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Evaluation::class);
    }

    /**
     * @return Evaluation[]
     */
    public function findByPortfolio(Portfolio $portfolio): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.portfolio = :portfolio')
            ->setParameter('portfolio', $portfolio)
            ->orderBy('e.dateModification', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Evaluation[]
     */
    public function findValideesByEtudiant(Etudiant $etudiant): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.etudiant = :etudiant')
            ->andWhere('e.statut = :statut')
            ->setParameter('etudiant', $etudiant)
            ->setParameter('statut', EvaluationGrilleStatutEnum::VALIDEE)
            ->orderBy('e.dateValidation', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Evaluation[]
     */
    public function findByDepartement(Departement $departement): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.departement = :departement')
            ->setParameter('departement', $departement)
            ->orderBy('e.dateModification', 'DESC')
            ->getQuery()
            ->getResult();
    }
}