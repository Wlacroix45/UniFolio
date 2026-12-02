<?php

namespace App\Repository;

use App\Entity\Departement;
use App\Entity\GrilleEvaluation;
use App\Enum\GrilleVisibiliteEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GrilleEvaluation>
 */
class GrilleEvaluationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GrilleEvaluation::class);
    }

    /**
     * Retourne les grilles visibles pour un département :
     * toutes celles du département + toutes les grilles publiques de l'IUT.
     *
     * @return GrilleEvaluation[]
     */
    public function findVisibleForDepartement(Departement $departement): array
    {
        return $this->createQueryBuilder('g')
            ->where('g.departement = :departement')
            ->orWhere('g.visibilite = :publique')
            ->setParameter('departement', $departement)
            ->setParameter('publique', GrilleVisibiliteEnum::PUBLIQUE)
            ->orderBy('g.dateModification', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return GrilleEvaluation[]
     */
    public function findByDepartement(Departement $departement): array
    {
        return $this->createQueryBuilder('g')
            ->where('g.departement = :departement')
            ->setParameter('departement', $departement)
            ->orderBy('g.dateModification', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return GrilleEvaluation[]
     */
    public function findPubliques(): array
    {
        return $this->createQueryBuilder('g')
            ->where('g.visibilite = :publique')
            ->setParameter('publique', GrilleVisibiliteEnum::PUBLIQUE)
            ->orderBy('g.dateModification', 'DESC')
            ->getQuery()
            ->getResult();
    }
}