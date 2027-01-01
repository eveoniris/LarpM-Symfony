<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StockEmprunt;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockEmprunt>
 */
class StockEmpruntRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StockEmprunt::class);
    }

    /**
     * Liste les dossiers selon leur statut.
     *
     * @return list<StockEmprunt>
     */
    public function findByStatut(string $statut): array
    {
        return $this
            ->createQueryBuilder('e')
            ->andWhere('e.statutDossier = :statut')
            ->setParameter('statut', $statut)
            ->orderBy('e.dateEmprunt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Liste les dossiers en cours.
     *
     * @return list<StockEmprunt>
     */
    public function findDossiersEnCours(): array
    {
        return $this->findByStatut('En cours');
    }

    /**
     * Liste les dossiers clôturés.
     *
     * @return list<StockEmprunt>
     */
    public function findDossiersClotures(): array
    {
        return $this->findByStatut('Clôturé');
    }

    /**
     * Liste les dossiers en litige.
     *
     * @return list<StockEmprunt>
     */
    public function findDossiersEnLitige(): array
    {
        return $this->findByStatut('Litige');
    }

    /**
     * Recherche un dossier par son numéro.
     */
    public function findOneByNumeroDossier(string $numero): ?StockEmprunt
    {
        return $this->findOneBy([
            'numeroDossier' => $numero,
        ]);
    }

    /**
     * Retrouve les dossiers d'un emprunteur.
     *
     * @return list<StockEmprunt>
     */
    public function findByNomEmprunteur(string $nom): array
    {
        return $this
            ->createQueryBuilder('e')
            ->andWhere('LOWER(e.nomEmprunteur) LIKE LOWER(:nom)')
            ->setParameter('nom', '%' . trim($nom) . '%')
            ->orderBy('e.dateEmprunt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Liste les dossiers dont la date de retour prévue est dépassée
     * et qui ne sont pas clôturés.
     *
     * @return list<StockEmprunt>
     */
    public function findDossiersEnRetard(): array
    {
        return $this
            ->createQueryBuilder('e')
            ->andWhere('e.dateRetourPrevue < :aujourdhui')
            ->andWhere('e.statutDossier NOT IN (:statutsExclus)')
            ->setParameter('aujourdhui', new \DateTimeImmutable('today'))
            ->setParameter('statutsExclus', ['Clôturé', 'Litige'])
            ->orderBy('e.dateRetourPrevue', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
