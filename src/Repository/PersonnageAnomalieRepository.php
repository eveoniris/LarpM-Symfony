<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Participant;
use App\Entity\PersonnageAnomalie;
use App\Enum\AnomalieType;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PersonnageAnomalie>
 */
class PersonnageAnomalieRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PersonnageAnomalie::class);
    }

    /**
     * Nombre de personnages par type d'anomalie.
     *
     * @return array<string, int> code => nombre
     */
    public function compterParCode(bool $gnActif = false): array
    {
        $queryBuilder = $this
            ->createQueryBuilder('a')
            ->select('a.code AS code, COUNT(a.id) AS nombre')
            ->groupBy('a.code');
        $this->filtrerGnActif($queryBuilder, $gnActif);

        $compteurs = [];
        /** @var list<array{code: AnomalieType, nombre: int|string}> $lignes */
        $lignes = $queryBuilder->getQuery()->getArrayResult();
        foreach ($lignes as $ligne) {
            $compteurs[$ligne['code']->value] = (int) $ligne['nombre'];
        }

        return $compteurs;
    }

    /** @return Paginator<PersonnageAnomalie> */
    public function rechercher(?AnomalieType $code, bool $gnActif, int $page, int $limit): Paginator
    {
        $limit = min(100, max(1, $limit));
        $queryBuilder = $this
            ->createQueryBuilder('a')
            ->join('a.personnage', 'p')
            ->addSelect('p')
            ->leftJoin('p.user', 'u')
            ->addSelect('u')
            ->orderBy('a.code', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult((max(1, $page) - 1) * $limit);

        if (null !== $code) {
            $queryBuilder->andWhere('a.code = :code')->setParameter('code', $code);
        }
        $this->filtrerGnActif($queryBuilder, $gnActif);

        return new Paginator($queryBuilder);
    }

    /** Date du dernier calcul, null si la table est vide. */
    public function dateDernierCalcul(): ?DateTimeImmutable
    {
        /** @var string|null $date */
        $date = $this->createQueryBuilder('a')->select('MAX(a.calculeLe)')->getQuery()->getSingleScalarResult();

        return null === $date ? null : new DateTimeImmutable($date);
    }

    private function filtrerGnActif(QueryBuilder $queryBuilder, bool $gnActif): void
    {
        if (!$gnActif) {
            return;
        }

        $queryBuilder->andWhere('EXISTS (SELECT pa.id FROM ' . Participant::class . ' pa JOIN pa.gn g WHERE pa.personnage = a.personnage AND g.actif = true)');
    }
}
