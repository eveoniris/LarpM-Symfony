<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DemandeDonnees;
use App\Entity\DemandeDonneesScenariste;
use App\Entity\User;
use DateInterval;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DemandeDonneesScenariste>
 */
class DemandeDonneesScenaristeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DemandeDonneesScenariste::class);
    }

    /**
     * Lignes d'un scénariste, les nettoyages à faire d'abord.
     *
     * @return list<DemandeDonneesScenariste>
     */
    public function findPourScenariste(User $scenariste): array
    {
        return $this
            ->createQueryBuilder('s')
            ->andWhere('s.scenariste = :scenariste')
            ->setParameter('scenariste', $scenariste)
            ->orderBy('s.nettoyageFaitLe', 'ASC')
            ->addOrderBy('s.notifieLe', 'DESC')
            ->addOrderBy('s.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<DemandeDonneesScenariste> */
    public function findPourDemande(DemandeDonnees $demande): array
    {
        return $this->findBy(['demande' => $demande], ['id' => 'ASC']);
    }

    /**
     * Scénaristes notifiés depuis plus de 14 jours, sans nettoyage fait ni rappel déjà envoyé.
     *
     * @return list<DemandeDonneesScenariste>
     */
    public function findARappeler(DateTimeImmutable $now): array
    {
        return $this
            ->createQueryBuilder('s')
            ->andWhere('s.scenariste IS NOT NULL')
            ->andWhere('s.nettoyageFaitLe IS NULL')
            ->andWhere('s.rappelLe IS NULL')
            ->andWhere('s.notifieLe <= :limite')
            ->setParameter('limite', $now->sub(new DateInterval(DemandeDonneesScenariste::DELAI_RAPPEL)))
            ->orderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
