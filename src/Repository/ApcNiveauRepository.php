<?php

namespace App\Repository;

use App\Entity\ApcNiveau;
use App\Entity\Departement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ApcNiveau>
 *
 * @method ApcNiveau|null find($id, $lockMode = null, $lockVersion = null)
 * @method ApcNiveau|null findOneBy(array $criteria, array $orderBy = null)
 * @method ApcNiveau[]    findAll()
 * @method ApcNiveau[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ApcNiveauRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApcNiveau::class);
    }

    public function createDepartementQueryBuilder(Departement $departement): QueryBuilder
    {
        return $this->createQueryBuilder('n')
            ->leftJoin('n.competences', 'c')->addSelect('c')
            ->leftJoin('c.referentiel', 'r')->addSelect('r')
            ->andWhere('r.departement = :departement')
            ->setParameter('departement', $departement)
            ->orderBy('r.annee_publication', 'DESC')
            ->addOrderBy('c.libelle', 'ASC')
            ->addOrderBy('n.ordre', 'ASC');
    }

    /**
     * @return ApcNiveau[]
     */
    public function findByDepartement(Departement $departement): array
    {
        return $this->createDepartementQueryBuilder($departement)
            ->getQuery()
            ->getResult();
    }

    public function findMaxId()
    {
        return $this->createQueryBuilder('n')
            ->select('MAX(n.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function save(ApcNiveau $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(ApcNiveau $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByAnnee($competence, $annee)
    {
        return $this->createQueryBuilder('n')
            ->join('n.competences', 'c')
            ->where('c.id = :competence')
            ->andWhere('n.ordre = :ordre')
            ->andWhere('n.orebutSupprimeLe IS NULL')
            ->setParameter('competence', $competence)
            ->setParameter('ordre', $annee)
            ->getQuery()
            ->getResult()
            ;
    }

    public function findByAnneeParcours($annee, $parcours)
    {
        $niveaux = $this->createQueryBuilder('n')
            ->innerJoin('n.apcParcours', 'p')
            ->where('n.ordre = :ordre')
            ->andWhere('p.id = :parcours')
            ->andWhere('n.orebutSupprimeLe IS NULL')
            ->setParameter('ordre', $annee->getOrdre())
            ->setParameter('parcours', $parcours->getId())
            ->getQuery()
            ->getResult();

        if ([] === $niveaux && null !== $parcours->getApcReferentiel()) {
            return $this->createQueryBuilder('n')
                ->innerJoin('n.competences', 'c')
                ->where('n.ordre = :ordre')
                ->andWhere('c.referentiel = :referentiel')
                ->setParameter('ordre', $annee->getOrdre())
                ->setParameter('referentiel', $parcours->getApcReferentiel())
                ->orderBy('n.id', 'ASC')
                ->getQuery()
                ->getResult();
        }

        return $niveaux;
    }

    public function findByGroupe($competence, $groupe)
    {
        return $this->createQueryBuilder('n')
            ->where('n.competences = :competence')
            ->andWhere('n.ordre = :ordre')
            ->andWhere('n.orebutSupprimeLe IS NULL')
            ->setParameter('competence', $competence)
            ->setParameter('ordre', $groupe)
            ->getQuery()
            ->getResult()
            ;
    }

    public function truncate(): void
    {
        $this->getEntityManager()->getConnection()->executeQuery('SET FOREIGN_KEY_CHECKS=0');
        $this->createQueryBuilder('n')
            ->delete()
            ->getQuery()
            ->execute();
        $this->getEntityManager()->getConnection()->executeQuery('SET FOREIGN_KEY_CHECKS=1');
    }

//    /**
//     * @return ApcNiveau[] Returns an array of ApcNiveau objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('n')
//            ->andWhere('n.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('n.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?ApcNiveau
//    {
//        return $this->createQueryBuilder('n')
//            ->andWhere('n.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
