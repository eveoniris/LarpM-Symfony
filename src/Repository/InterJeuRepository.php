<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\InterJeu;

/**
 * @extends BaseRepository<InterJeu>
 */
class InterJeuRepository extends BaseRepository
{
    /** @return list<InterJeu> Les inter-jeux dont la date réelle est strictement à venir. */
    public function findAVenir(): array
    {
        /** @var list<InterJeu> $interJeux */
        $interJeux = $this
            ->createQueryBuilder('i')
            ->where('i.dateReel > :aujourdhui')
            ->setParameter('aujourdhui', new \DateTime('today'), \Doctrine\DBAL\Types\Types::DATE_MUTABLE)
            ->orderBy('i.dateReel', 'ASC')
            ->getQuery()
            ->getResult();

        return $interJeux;
    }

    /** @return array<int|string, string|array<string, mixed>|null> */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            self::SEARCH_ALL,
            $alias . '.nom',
            $alias . '.anneeJeu',
        ];
    }

    /** @return array<string, string> */
    public function translateAttributes(): array
    {
        $alias = static::getEntityAlias();

        return [
            ...parent::translateAttributes(),
            $alias . '.nom' => 'Nom',
            $alias . '.anneeJeu' => 'Année en jeu',
        ];
    }
}
