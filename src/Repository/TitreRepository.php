<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OrderBy;
use App\Entity\Titre;

/**
 * LarpManager\Repository\TitreRepository.
 *
 * @author kevin
 *
 * @extends BaseRepository<Titre>
 */
class TitreRepository extends BaseRepository
{
    /**
     * Trouve tous les titres classé par renommé.
     */
    /** @return array<int, \App\Entity\Titre> */
    public function findByRenomme(): array
    {
        return $this->getEntityManager()->createQuery('SELECT t FROM App\Entity\Titre t ORDER BY t.renomme ASC')->getResult();
    }

    /** @return array<int, string> */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            self::SEARCH_ALL,
            $alias . '.label',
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
            'renomme' => [
                OrderBy::ASC => [$alias . '.renomme' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.renomme' => OrderBy::DESC],
            ],
        ];
    }
}
