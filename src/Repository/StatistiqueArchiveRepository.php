<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Gn;
use App\Entity\StatistiqueArchive;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StatistiqueArchive>
 */
class StatistiqueArchiveRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StatistiqueArchive::class);
    }

    public function findOneByGn(Gn $gn): ?StatistiqueArchive
    {
        return $this->findOneBy(['gn' => $gn]);
    }
}
