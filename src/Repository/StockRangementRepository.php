<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StockLocalisation;
use App\Entity\StockRangement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockRangement>
 */
class StockRangementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StockRangement::class);
    }

    /**
     * Liste tous les rangements actifs.
     *
     * @return list<StockRangement>
     */
    public function findRangementsActifs(): array
    {
        return $this
            ->createQueryBuilder('r')
            ->innerJoin('r.localisation', 'l')
            ->andWhere('r.actif = :actif')
            ->andWhere('l.actif = :actif')
            ->setParameter('actif', true)
            ->orderBy('r.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche un rangement par son code.
     *
     * ATTENTION : un code de rangement n'est unique qu'à l'intérieur d'une localisation.
     * Pour une recherche opérationnelle, utiliser findOneByCodeEtLocalisation().
     */
    public function findOneByCode(string $code): ?StockRangement
    {
        return $this->findOneBy([
            'code' => strtoupper(trim($code)),
        ]);
    }

    /**
     * Liste les rangements d'une localisation.
     *
     * @return list<StockRangement>
     */
    public function findByLocalisation(StockLocalisation $localisation): array
    {
        return $this
            ->createQueryBuilder('r')
            ->andWhere('r.localisation = :localisation')
            ->setParameter('localisation', $localisation)
            ->orderBy('r.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche des rangements par nom.
     *
     * @return list<StockRangement>
     */
    public function findByNom(string $nom): array
    {
        return $this
            ->createQueryBuilder('r')
            ->andWhere('LOWER(r.nom) LIKE LOWER(:nom)')
            ->setParameter('nom', '%' . trim($nom) . '%')
            ->orderBy('r.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Liste les rangements qui contiennent au moins un objet.
     *
     * @return list<StockRangement>
     */
    public function findRangementsAvecObjets(): array
    {
        return $this
            ->createQueryBuilder('r')
            ->innerJoin('App\Entity\StockObjet', 'o', 'WITH', 'o.rangement = r')
            ->distinct()
            ->orderBy('r.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche un rangement par code dans une localisation donnée.
     */
    public function findOneByCodeEtLocalisation(
        string $code,
        StockLocalisation $localisation,
    ): ?StockRangement {
        return $this->findOneBy([
            'code' => strtoupper(trim($code)),
            'localisation' => $localisation,
        ]);
    }
}
