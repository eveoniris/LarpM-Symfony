<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ExportDonnees;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ExportDonnees>
 */
class ExportDonneesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExportDonnees::class);
    }

    public function findOneValideParEmpreinte(string $tokenHash, DateTimeImmutable $now): ?ExportDonnees
    {
        return $this
            ->createQueryBuilder('e')
            ->andWhere('e.tokenHash = :hash')
            ->andWhere('e.revoqueLe IS NULL')
            ->andWhere("e.fichier <> ''")
            ->andWhere('e.expireLe > :now')
            ->setParameter('hash', $tokenHash)
            ->setParameter('now', $now)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Exports encore actifs dont l'échéance est passée : le fichier est à supprimer.
     *
     * @return list<ExportDonnees>
     */
    public function findAPurger(DateTimeImmutable $now): array
    {
        return $this
            ->createQueryBuilder('e')
            ->andWhere('e.revoqueLe IS NULL')
            ->andWhere('e.expireLe <= :now')
            ->setParameter('now', $now)
            ->orderBy('e.expireLe', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
