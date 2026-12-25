<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CarteSymbole;
use App\Entity\Gn;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarteSymbole>
 */
class CarteSymboleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CarteSymbole::class);
    }

    /**
     * Symboles permanents et symboles de l'opus demandé.
     *
     * @return list<CarteSymbole>
     */
    public function findPourOpus(?Gn $gn): array
    {
        $query = $this->createQueryBuilder('s')->where('s.gn IS NULL')->orderBy('s.id', 'ASC');
        if (null !== $gn) {
            $query->orWhere('s.gn = :gn')->setParameter('gn', $gn);
        }

        return array_values($query->getQuery()->getResult());
    }
}
