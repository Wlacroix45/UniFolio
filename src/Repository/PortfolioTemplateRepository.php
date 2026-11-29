<?php

namespace App\Repository;

use App\Entity\Annee;
use App\Entity\ApcParcours;
use App\Entity\Departement;
use App\Entity\PortfolioTemplate;
use App\Enum\PortfolioTemplateStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PortfolioTemplate>
 */
class PortfolioTemplateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PortfolioTemplate::class);
    }

    /**
     * @return PortfolioTemplate[]
     */
    public function findByDepartement(
        Departement $departement,
        ?PortfolioTemplateStatusEnum $statut = null,
        bool $includeDrafts = true
    ): array {
        if (!$includeDrafts && PortfolioTemplateStatusEnum::BROUILLON === $statut) {
            return [];
        }

        $qb = $this->createQueryBuilder('pt')
            ->leftJoin('pt.annee', 'a')->addSelect('a')
            ->leftJoin('pt.apcParcours', 'p')->addSelect('p')
            ->leftJoin('pt.apcReferentiel', 'r')->addSelect('r')
            ->leftJoin('pt.competencesCibles', 'cc')->addSelect('cc')
            ->leftJoin('pt.sections', 's')->addSelect('s')
            ->andWhere('pt.departement = :departement')
            ->setParameter('departement', $departement)
            ->orderBy('pt.updatedAt', 'DESC')
            ->addOrderBy('pt.createdAt', 'DESC')
            ->addOrderBy('s.ordre', 'ASC');

        if (null !== $statut) {
            $qb->andWhere('pt.statut = :statut')
                ->setParameter('statut', $statut);
        } elseif (!$includeDrafts) {
            $qb->andWhere('pt.statut != :draft')
                ->setParameter('draft', PortfolioTemplateStatusEnum::BROUILLON);
        }

        return $qb->getQuery()->getResult();
    }

    public function findOneWithDetails(int $id): ?PortfolioTemplate
    {
        return $this->createQueryBuilder('pt')
            ->leftJoin('pt.departement', 'd')->addSelect('d')
            ->leftJoin('pt.enseignant', 'e')->addSelect('e')
            ->leftJoin('pt.apcReferentiel', 'r')->addSelect('r')
            ->leftJoin('pt.annee', 'a')->addSelect('a')
            ->leftJoin('pt.apcParcours', 'p')->addSelect('p')
            ->leftJoin('pt.competencesCibles', 'cc')->addSelect('cc')
            ->leftJoin('cc.competences', 'ccc')->addSelect('ccc')
            ->leftJoin('pt.sections', 's')->addSelect('s')
            ->leftJoin('s.competencesCibles', 'scc')->addSelect('scc')
            ->leftJoin('scc.competences', 'sccc')->addSelect('sccc')
            ->andWhere('pt.id = :id')
            ->setParameter('id', $id)
            ->orderBy('s.ordre', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return PortfolioTemplate[]
     */
    public function findPublishedForEtudiant(
        Departement $departement,
        ?Annee $annee = null,
        ?ApcParcours $parcours = null
    ): array {
        $qb = $this->createQueryBuilder('pt')
            ->leftJoin('pt.annee', 'a')->addSelect('a')
            ->leftJoin('pt.apcParcours', 'p')->addSelect('p')
            ->leftJoin('pt.apcReferentiel', 'r')->addSelect('r')
            ->leftJoin('pt.sections', 's')->addSelect('s')
            ->leftJoin('pt.competencesCibles', 'cc')->addSelect('cc')
            ->andWhere('pt.departement = :departement')
            ->andWhere('pt.statut = :statut')
            ->setParameter('departement', $departement)
            ->setParameter('statut', PortfolioTemplateStatusEnum::PUBLIE)
            ->orderBy('pt.updatedAt', 'DESC')
            ->addOrderBy('pt.createdAt', 'DESC')
            ->addOrderBy('s.ordre', 'ASC');

        if (null !== $annee) {
            $qb->andWhere('pt.annee IS NULL OR pt.annee = :annee')
                ->setParameter('annee', $annee);
        }

        if (null !== $parcours) {
            $qb->andWhere('pt.apcParcours IS NULL OR pt.apcParcours = :parcours')
                ->setParameter('parcours', $parcours);
        }

        return $qb->getQuery()->getResult();
    }
}
