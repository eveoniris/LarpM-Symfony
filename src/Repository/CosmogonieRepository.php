<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OrderBy;
use App\Entity\Cosmogonie;

/**
 * @extends BaseRepository<Cosmogonie>
 */
class CosmogonieRepository extends BaseRepository
{
    /** @return array<string, array<string, mixed>> */
    public function sortAttributes(?string $alias = null): array
    {
        $alias ??= static::getEntityAlias();

        return [
            ...parent::sortAttributes($alias),
            'titre' => [
                OrderBy::ASC => [$alias . '.titre' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.titre' => OrderBy::DESC],
            ],
            'description' => [
                OrderBy::ASC => [$alias . '.description' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.description' => OrderBy::DESC],
            ],
        ];
    }

    /** @return array<int, string> */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            self::SEARCH_ALL,
            $alias . '.titre',
            $alias . '.description',
        ];
    }
}
