<?php

namespace App\Repository;

use App\Entity\Annee;
use App\Entity\Departement;
use App\Entity\Diplome;
use App\Entity\Enseignant;
use App\Entity\EnseignantDepartement;
use App\Entity\Etudiant;
use App\Entity\Groupe;
use App\Entity\Semestre;
use App\Entity\TypeGroupe;
use App\Exception\ImportErrorType;
use App\Exception\ImportException;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Departement>
 *
 * @method Departement|null find($id, $lockMode = null, $lockVersion = null)
 * @method Departement|null findOneBy(array $criteria, array $orderBy = null)
 * @method Departement[]    findAll()
 * @method Departement[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class DepartementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Departement::class);
    }

    public function findMaxId()
    {
        return $this->createQueryBuilder('d')
            ->select('MAX(d.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Retrouve un département par ID (valeur numérique), puis par sigle, puis par libellé.
     * La casse est ignorée par la collation MySQL (utf8mb4_0900_ai_ci).
     *
     * @throws ImportException si plusieurs départements portent ce libellé
     */
    public function findOneByIdentifiant(string $valeur): ?Departement
    {
        $valeur = trim($valeur);
        if ('' === $valeur) {
            return null;
        }

        if (ctype_digit($valeur)) {
            return $this->find((int) $valeur);
        }

        $departement = $this->findOneBy(['sigle' => $valeur]);
        if (null !== $departement) {
            return $departement;
        }

        $departements = $this->findBy(['libelle' => $valeur]);
        if (count($departements) > 1) {
            throw new ImportException(
                ImportErrorType::DonneesInvalides,
                sprintf('Plusieurs départements correspondent à « %s », utilisez le sigle ou l\'ID.', $valeur)
            );
        }

        return $departements[0] ?? null;
    }

    public function save(Departement $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Departement $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @throws NonUniqueResultException
     */
    public function findDepartementEtudiant(Etudiant $etudiant): ?Departement
    {
        return $this->createQueryBuilder('f')
            ->innerJoin(Diplome::class, 'd', 'WITH', 'd.departement = f.id')
            ->innerJoin(Annee::class, 'a', 'WITH', 'a.diplome = d.id')
            ->innerJoin(Semestre::class, 's', 'WITH', 's.annee = a.id')
            ->innerJoin(Etudiant::class, 'e', 'WITH', 'e.semestre = s.id')
            ->where('e.id = :etudiant')
            ->setParameter('etudiant', $etudiant->getId())
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findDepartementEnseignant(Enseignant $enseignant): array
    {
        return $this->createQueryBuilder('f')
            ->innerJoin(EnseignantDepartement::class, 'p', 'WITH', 'p.departement = f.id')
            ->where('p.enseignant = :enseignant')
            ->setParameter('enseignant', $enseignant->getId())
            ->getQuery()
            ->getResult();
    }

    public function findDepartementEnseignantDefaut(Enseignant $enseignant): array
    {
        return $this->createQueryBuilder('f')
            ->innerJoin(EnseignantDepartement::class, 'p', 'WITH', 'p.departement = f.id')
            ->where('p.enseignant = :enseignant')
            ->andWhere('p.defaut = :defaut')
            ->setParameter('enseignant', $enseignant->getId())
            ->setParameter('defaut', true)
            ->getQuery()
            ->getResult();
    }

    public function truncate(): void
    {
        $this->createQueryBuilder('d')
            ->delete()
            ->getQuery()
            ->execute();
    }
}
