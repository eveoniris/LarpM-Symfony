<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DemandeDonnees;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DemandeDonnees>
 */
class DemandeDonneesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DemandeDonnees::class);
    }

    /**
     * Demandes non terminées d'une personne (une seule demande d'effacement ouverte à la fois).
     *
     * @return list<DemandeDonnees>
     */
    public function findOuvertesPourUser(User $user): array
    {
        return $this
            ->createQueryBuilder('d')
            ->andWhere('d.user = :user')
            ->andWhere('d.statut NOT IN (:finaux)')
            ->setParameter('user', $user)
            ->setParameter('finaux', self::statutsTermines())
            ->orderBy('d.demandeeLe', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Demandes suspendues dont la date de relance est atteinte (commande quotidienne).
     *
     * @return list<DemandeDonnees>
     */
    public function findARelancer(DateTimeImmutable $now): array
    {
        return $this
            ->createQueryBuilder('d')
            ->andWhere('d.statut = :suspendue')
            ->andWhere('d.relanceLe IS NOT NULL')
            ->andWhere('d.relanceLe <= :now')
            ->setParameter('suspendue', DemandeDonneesStatut::SUSPENDUE)
            ->setParameter('now', $now)
            ->orderBy('d.relanceLe', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Demandes d'effacement ou de désactivation confirmées ou suspendues, à traiter par la commande quotidienne.
     *
     * @return list<DemandeDonnees>
     */
    public function findATraiter(DateTimeImmutable $now): array
    {
        return $this
            ->createQueryBuilder('d')
            ->andWhere('d.statut IN (:statuts)')
            ->andWhere('d.type IN (:types)')
            ->andWhere('d.confirmeeLe IS NOT NULL')
            ->andWhere('d.confirmeeLe <= :now')
            ->setParameter('statuts', [DemandeDonneesStatut::CONFIRMEE, DemandeDonneesStatut::SUSPENDUE])
            ->setParameter('types', [DemandeDonneesType::EFFACEMENT_PARTIEL, DemandeDonneesType::EFFACEMENT_TOTAL, DemandeDonneesType::DESACTIVATION])
            ->setParameter('now', $now)
            ->orderBy('d.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Demandes non terminées dont l'échéance légale est dépassée (alerte admin).
     *
     * @return list<DemandeDonnees>
     */
    public function findEnRetard(DateTimeImmutable $now): array
    {
        return $this
            ->createQueryBuilder('d')
            ->andWhere('d.statut NOT IN (:finaux)')
            ->andWhere('d.echeanceLe < :now')
            ->setParameter('finaux', self::statutsTermines())
            ->setParameter('now', $now)
            ->orderBy('d.echeanceLe', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<DemandeDonneesStatut> */
    private static function statutsTermines(): array
    {
        return array_values(array_filter(DemandeDonneesStatut::cases(), static fn (DemandeDonneesStatut $statut): bool => $statut->estTerminee()));
    }
}
