<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OrderBy;
use App\Entity\Ingredient;

/**
 * LarpManager\Repository\IngredientRepository.
 *
 * @author Kevin F.
 *
 * @extends BaseRepository<Ingredient>
 */
class IngredientRepository extends BaseRepository
{
    /**
     * Find all ingredients ordered by label.
     */
    /** @return array<int, \App\Entity\Ingredient> */
    public function findAllOrderedByLabel(): array
    {
        return $this->getEntityManager()->createQuery('SELECT i FROM App\Entity\Ingredient i ORDER BY i.label ASC, i.niveau ASC')->getResult();
    }

    /** @return array<int, string> */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            self::SEARCH_ALL,
            $alias . '.label',
            $alias . '.description',
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public function sortAttributes(?string $alias = null): array
    {
        $alias ??= static::getEntityAlias();

        return [
            'label' => [
                OrderBy::ASC => [$alias . '.label' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.label' => OrderBy::DESC],
            ],
            'color' => [
                OrderBy::ASC => [$alias . '.niveau' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.niveau' => OrderBy::DESC],
            ],
            'niveau' => [
                OrderBy::ASC => [$alias . '.niveau' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.niveau' => OrderBy::DESC],
            ],
            'dose' => [
                OrderBy::ASC => [$alias . '.dose' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.dose' => OrderBy::DESC],
            ],
        ];
    }
}
