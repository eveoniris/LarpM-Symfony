<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OrderBy;
use App\Entity\Level;

/**
 * @extends BaseRepository<Level>
 */
class LevelRepository extends BaseRepository
{
    /** @return array<int|string, string|array<string, mixed>|null> */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            ...parent::searchAttributes(),
            $alias . '.label',
            $alias . '.cout',
            $alias . '.cout_favori',
            $alias . '.cout_meconu',
            $alias . '.index',
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public function sortAttributes(?string $alias = null): array
    {
        $alias ??= static::getEntityAlias();

        return [
            ...parent::sortAttributes($alias),
            'index' => [
                OrderBy::ASC => [$alias . '.index' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.index' => OrderBy::DESC],
            ],
            'label' => [
                OrderBy::ASC => [$alias . '.label' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.label' => OrderBy::DESC],
            ],
            'cout' => [
                OrderBy::ASC => [$alias . '.cout' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.cout' => OrderBy::DESC],
            ],
            'coutFavori' => [
                OrderBy::ASC => [$alias . '.cout_favori' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.cout_favori' => OrderBy::DESC],
            ],
            'coutMeconu' => [
                OrderBy::ASC => [$alias . '.cout_meconu' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.cout_meconu' => OrderBy::DESC],
            ],
        ];
    }

    /** @return array<string, string> */
    public function translateAttributes(): array
    {
        return [
            ...parent::translateAttributes(),
            'index' => $this->translator->trans('Niveau', domain: 'repository'),
            'label' => $this->translator->trans('Libellé', domain: 'repository'),
            'cout' => $this->translator->trans('cout XP', domain: 'repository'),
            'cout_favori' => $this->translator->trans('cout XP favori', domain: 'repository'),
            'cout_meconu' => $this->translator->trans('cout XP méconnu', domain: 'repository'),
        ];
    }
}
