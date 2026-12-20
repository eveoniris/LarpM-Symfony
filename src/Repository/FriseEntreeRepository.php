<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\FriseEntree;

/**
 * @extends BaseRepository<FriseEntree>
 */
class FriseEntreeRepository extends BaseRepository
{
    /** @return array<int, string> */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            self::SEARCH_ALL,
            $alias . '.titre',
        ];
    }
}
