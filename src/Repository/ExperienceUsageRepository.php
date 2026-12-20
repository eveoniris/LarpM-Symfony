<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OrderBy;
use Doctrine\ORM\QueryBuilder;
use App\Entity\ExperienceUsage;

/**
 * @extends BaseRepository<ExperienceUsage>
 */
class ExperienceUsageRepository extends BaseRepository
{
    /** @param string|array<string, mixed>|null $attributes */
    public function search(
        mixed $search = null,
        string|array|null $attributes = self::SEARCH_NOONE,
        ?OrderBy $orderBy = null,
        ?string $alias = null,
        ?QueryBuilder $query = null,
    ): QueryBuilder {
        $alias ??= static::getEntityAlias();
        $query ??= $this->createQueryBuilder($alias);

        return parent::search($search, $attributes, $orderBy, $alias, $query);
    }
}
