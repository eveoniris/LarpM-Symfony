<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Groupe;
use App\Entity\Navire;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Navire>
 */
class NavireRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Navire::class);
    }

    /** Numéro permanent du prochain navire du groupe. */
    public function prochainNumero(Groupe $groupe): int
    {
        return 1
        + (int) $this
            ->createQueryBuilder('n')
            ->select('MAX(n.numero)')
            ->where('n.groupe = :groupe')
            ->setParameter('groupe', $groupe)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
