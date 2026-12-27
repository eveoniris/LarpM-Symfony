<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StockLocalisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockLocalisation>
 */
class StockLocalisationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StockLocalisation::class);
    }

    /**
     * Liste toutes les localisations actives.
     *
     * @return list<StockLocalisation>
     */
    public function findLocalisationsActives(): array
    {
        return $this
            ->createQueryBuilder('l')
            ->andWhere('l.actif = :actif')
            ->setParameter('actif', true)
            ->orderBy('l.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche une localisation par son code (CONT1, ORAN2, etc.).
     */
    public function findOneByCode(string $code): ?StockLocalisation
    {
        return $this->findOneBy([
            'code' => strtoupper(trim($code)),
        ]);
    }

    /**
     * Recherche des localisations par nom.
     *
     * @return list<StockLocalisation>
     */
    public function findByNom(string $nom): array
    {
        return $this
            ->createQueryBuilder('l')
            ->andWhere('LOWER(l.nom) LIKE LOWER(:nom)')
            ->setParameter('nom', '%' . trim($nom) . '%')
            ->orderBy('l.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Affiche une localisation avec ses rangements.
     */
    public function findAvecRangements(int $id): ?StockLocalisation
    {
        return $this
            ->createQueryBuilder('l')
            ->leftJoin('l.stockRangements', 'r')
            ->addSelect('r')
            ->andWhere('l.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Liste les localisations qui contiennent au moins un objet.
     *
     * @return list<StockLocalisation>
     */
    public function findLocalisationsAvecObjets(): array
    {
        return $this
            ->createQueryBuilder('l')
            ->innerJoin('App\Entity\StockObjet', 'o', 'WITH', 'o.localisation = l')
            ->distinct()
            ->orderBy('l.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Vrai si au moins un de ces codes est celui d'une localisation existante.
     *
     * @param list<string> $codes
     */
    public function existeParmi(array $codes): bool
    {
        return [] !== $codes && $this->count(['code' => $codes]) > 0;
    }
}
