<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DemandeDonnees;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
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

    /** Filtres de la page admin, hors statut précis (la valeur d'un statut est aussi acceptée). */
    public const array FILTRES = ['ouvertes', 'a_relancer', 'en_retard', 'validation', 'terminees', 'toutes'];

    /**
     * Liste admin paginée, triée par échéance (la plus proche d'abord).
     *
     * @return Paginator<DemandeDonnees>
     */
    public function rechercher(string $filtre, DateTimeImmutable $now, int $page, int $limit, bool $echeanceDesc = false): Paginator
    {
        $limit = min(100, max(1, $limit));
        $queryBuilder = $this
            ->createQueryBuilder('d')
            ->orderBy('d.echeanceLe', $echeanceDesc ? 'DESC' : 'ASC')
            ->addOrderBy('d.id', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult((max(1, $page) - 1) * $limit);

        $this->appliquerFiltre($queryBuilder, $filtre, $now);

        return new Paginator($queryBuilder);
    }

    /**
     * Demandes (tous statuts) d'une personne retrouvée par une adresse e-mail exacte : empreinte du registre
     * (adresse de connexion au moment de la demande, survit à l'anonymisation), adresse de connexion ou de contact actuelle.
     *
     * @return Paginator<DemandeDonnees>
     */
    public function rechercherParEmail(string $email, string $empreinte, int $limit = 50): Paginator
    {
        $queryBuilder = $this
            ->createQueryBuilder('d')
            ->leftJoin('d.user', 'u')
            ->andWhere('d.identifiantPseudonyme = :empreinte OR LOWER(u.email) = :email OR LOWER(u.email_contact) = :email')
            ->setParameter('empreinte', $empreinte)
            ->setParameter('email', mb_strtolower(trim($email)))
            ->orderBy('d.id', 'DESC')
            ->setMaxResults(min(100, max(1, $limit)));

        return new Paginator($queryBuilder);
    }

    /**
     * Compteurs de l'en-tête de la page admin.
     *
     * @return array{ouvertes: int, suspendues: int, a_relancer: int, en_retard: int}
     */
    public function compter(DateTimeImmutable $now): array
    {
        $resultat = [];
        foreach (['ouvertes' => 'ouvertes', 'suspendues' => DemandeDonneesStatut::SUSPENDUE->value, 'a_relancer' => 'a_relancer', 'en_retard' => 'en_retard'] as $cle => $filtre) {
            $queryBuilder = $this->createQueryBuilder('d')->select('COUNT(d.id)');
            $this->appliquerFiltre($queryBuilder, $filtre, $now);
            $resultat[$cle] = (int) $queryBuilder->getQuery()->getSingleScalarResult();
        }

        return $resultat;
    }

    private function appliquerFiltre(QueryBuilder $queryBuilder, string $filtre, DateTimeImmutable $now): void
    {
        $statut = DemandeDonneesStatut::tryFrom($filtre);
        if ($statut instanceof DemandeDonneesStatut) {
            $queryBuilder->andWhere('d.statut = :statut')->setParameter('statut', $statut);

            return;
        }

        match ($filtre) {
            'a_relancer' => $queryBuilder
                ->andWhere('d.statut = :suspendue AND d.relanceLe IS NOT NULL AND d.relanceLe <= :now')
                ->setParameter('suspendue', DemandeDonneesStatut::SUSPENDUE)
                ->setParameter('now', $now),
            'en_retard' => $queryBuilder
                ->andWhere('d.statut NOT IN (:finaux) AND d.echeanceLe < :now')
                ->setParameter('finaux', self::statutsTermines())
                ->setParameter('now', $now),
            'validation' => $queryBuilder->andWhere('d.statut = :validation')->setParameter('validation', DemandeDonneesStatut::EN_COURS_VALIDATION),
            'terminees' => $queryBuilder->andWhere('d.statut IN (:finaux)')->setParameter('finaux', self::statutsTermines()),
            'toutes' => null,
            default => $queryBuilder->andWhere('d.statut NOT IN (:finaux)')->setParameter('finaux', self::statutsTermines()),
        };
    }

    /** @return list<DemandeDonneesStatut> */
    private static function statutsTermines(): array
    {
        return array_values(array_filter(DemandeDonneesStatut::cases(), static fn (DemandeDonneesStatut $statut): bool => $statut->estTerminee()));
    }
}
