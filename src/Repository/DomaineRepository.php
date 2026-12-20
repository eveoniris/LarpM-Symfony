<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OrderBy;
use Doctrine\ORM\QueryBuilder;
use App\Entity\Domaine;

/**
 * @extends BaseRepository<Domaine>
 */
class DomaineRepository extends BaseRepository
{
    /** @param string|array<int|string, string|array<string, mixed>|null>|null $attributes */
    public function search(
        mixed $search = null,
        string|array|null $attributes = self::SEARCH_NOONE,
        ?OrderBy $orderBy = null,
        ?string $alias = null,
        ?QueryBuilder $query = null,
    ): QueryBuilder {
        return parent::search($search, $attributes, $orderBy ?? $this->orderBy, $alias ?? static::getEntityAlias());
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
            'description' => [
                OrderBy::ASC => [$alias . '.description' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.description' => OrderBy::DESC],
            ],
        ];
    }

    /** @return array<string, string> */
    public function translateAttributes(): array
    {
        $attributes = parent::translateAttributes();
        unset(parent::translateAttributes()['id']);
        $attributes['label'] = $this->translator->trans('Libellé', domain: 'repository');
        $attributes['description'] = $this->translator->trans('Description', domain: 'repository');

        return $attributes;
    }
}
