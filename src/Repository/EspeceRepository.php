<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Espece;
use App\Entity\Personnage;
use App\Service\OrderBy;

class EspeceRepository extends BaseRepository
{
    /**
     * Nombre de personnages porteurs de l'espèce (un COUNT : une espèce peut en compter des milliers).
     */
    public function countPersonnages(Espece $espece): int
    {
        return (int) $this->getEntityManager()
            ->createQuery('SELECT COUNT(DISTINCT p.id) FROM ' . Personnage::class . ' p JOIN p.especes e WHERE e = :espece')
            ->setParameter('espece', $espece)
            ->getSingleScalarResult();
    }

    /** @return array<int, string> */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            self::SEARCH_ALL,
            $alias . '.nom', // => 'Libellé',
            $alias . '.description', // => 'Description',
            $alias . '.type',
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public function sortAttributes(?string $alias = null): array
    {
        $alias ??= static::getEntityAlias();

        return [
            ...parent::sortAttributes($alias),
            $alias . '.nom' => [
                OrderBy::ASC => [$alias . '.nom' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.nom' => OrderBy::DESC],
            ],
            $alias . '.description' => [
                OrderBy::ASC => [$alias . '.description' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.description' => OrderBy::DESC],
            ],
            'type' => [
                OrderBy::ASC => [$alias . '.type' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.type' => OrderBy::DESC],
            ],
        ];
    }

    /** @return array<string, string> */
    public function translateAttributes(): array
    {
        return [
            ...parent::translateAttributes(),
            'description' => $this->translator->trans('Description', domain: 'repository'),
            'nom' => $this->translator->trans('Nom', domain: 'repository'),
            'type' => $this->translator->trans('Type', domain: 'repository'),
        ];
    }
}
