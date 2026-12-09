<?php

declare(strict_types=1);

namespace App\Repository;

class RestrictionRepository extends BaseRepository
{
    /** @return array<int, \App\Entity\Restriction> */
    public function findAllOrderedByLabel(): array
    {
        /** @var array<int, \App\Entity\Restriction> */
        return $this->findBy([], ['label' => 'ASC']);
    }

    /**
     * Valeurs proposées aux utilisateurs, dans l'ordre d'affichage : les actives, plus celles déjà choisies.
     *
     * @param array<int, \App\Entity\Restriction> $dejaChoisies
     */
    public function createProposeesQueryBuilder(array $dejaChoisies = []): \Doctrine\ORM\QueryBuilder
    {
        $qb = $this->createQueryBuilder('r')->where('r.actif = true');
        if ([] !== $dejaChoisies) {
            $qb->orWhere('r IN (:dejaChoisies)')->setParameter('dejaChoisies', $dejaChoisies);
        }

        return $qb->orderBy('r.ordre', 'ASC')->addOrderBy('r.label', 'ASC');
    }
}
