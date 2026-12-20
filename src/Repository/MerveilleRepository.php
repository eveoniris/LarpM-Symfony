<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OrderBy;
use Doctrine\ORM\QueryBuilder;
use App\Entity\Merveille;

/**
 * @extends BaseRepository<Merveille>
 */
class MerveilleRepository extends BaseRepository
{
    /** @param string|array<int|string, string|array<string, mixed>|null>|null $attributes */
    public function search(
        mixed $search = null,
        string|array|null $attributes = self::SEARCH_NOONE,
        ?OrderBy $orderBy = null,
        ?string $alias = null,
        ?QueryBuilder $query = null,
    ): QueryBuilder {
        $alias ??= static::getEntityAlias();
        $query ??= $this->createQueryBuilder($alias);

        // Jointures nécessaires aux tris sur le bonus et le territoire (relations facultatives)
        $query->leftJoin($alias . '.bonus', 'bonus');
        $query->leftJoin($alias . '.territoire', 'territoire');

        return parent::search($search, $attributes, $orderBy, $alias, $query);
    }

    /** @return array<string, array<string, mixed>> */
    public function sortAttributes(?string $alias = null): array
    {
        $alias ??= static::getEntityAlias();

        return [
            ...parent::sortAttributes($alias),
            'nom' => [
                OrderBy::ASC => [$alias . '.nom' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.nom' => OrderBy::DESC],
            ],
            'description' => [
                OrderBy::ASC => [$alias . '.description' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.description' => OrderBy::DESC],
            ],
            'statut' => [
                OrderBy::ASC => [$alias . '.statut' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.statut' => OrderBy::DESC],
            ],
            'bonus' => [
                OrderBy::ASC => ['bonus.titre' => OrderBy::ASC],
                OrderBy::DESC => ['bonus.titre' => OrderBy::DESC],
            ],
            'territoire' => [
                OrderBy::ASC => ['territoire.nom' => OrderBy::ASC],
                OrderBy::DESC => ['territoire.nom' => OrderBy::DESC],
            ],
        ];
    }

    /** @return array<int, string> */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            self::SEARCH_ALL,
            $alias . '.nom',
            $alias . '.description',
        ];
    }

    /** @return array<int, \App\Entity\Merveille> */
    public function findAllActiveOrderedByLabel(): array
    {
        return $this
            ->getEntityManager()
            ->createQuery(<<<'DQL'
                SELECT m 
                FROM App\Entity\Merveille m 
                WHERE m.statut = 'active'
                ORDER BY m.nom ASC
                DQL)
            ->getResult();
    }
}
