<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Espece;
use App\Entity\EspeceBonus;
use App\Entity\Personnage;
use App\Entity\PersonnageBonus;
use App\Enum\PersonnageBonusSource;
use App\Enum\Status;
use App\Service\OrderBy;

/**
 * @extends BaseRepository<Espece>
 */
class EspeceRepository extends BaseRepository
{
    /**
     * Nombre de personnages porteurs de l'espèce (un COUNT : une espèce peut en compter des milliers).
     */
    public function countPersonnages(Espece $espece): int
    {
        return (int) $this
            ->getEntityManager()
            ->createQuery('SELECT COUNT(DISTINCT p.id) FROM ' . Personnage::class . ' p JOIN p.especes e WHERE e = :espece')
            ->setParameter('espece', $espece)
            ->getSingleScalarResult();
    }

    /**
     * Bonus actifs de l'espèce, avec le nombre de personnages qui les portent via l'espèce (une seule requête).
     *
     * @return list<array{especeBonus: EspeceBonus, personnages: int}>
     */
    public function findBonusActifsAvecPersonnages(Espece $espece): array
    {
        /** @var list<array{0: EspeceBonus, personnages: int|string}> $rows */
        $rows = $this
            ->getEntityManager()
            ->createQuery(
                'SELECT eb, b, (SELECT COUNT(DISTINCT IDENTITY(pb.personnage)) FROM '
                . PersonnageBonus::class
                . ' pb'
                . ' WHERE pb.espece = eb.espece AND pb.bonus = eb.bonus AND (pb.source = :source OR pb.source IS NULL)) AS personnages'
                . ' FROM '
                . EspeceBonus::class
                . ' eb JOIN eb.bonus b'
                . ' WHERE eb.espece = :espece AND eb.status = :status ORDER BY b.titre ASC, eb.id ASC',
            )
            ->setParameters(['espece' => $espece, 'source' => PersonnageBonusSource::ESPECE->value, 'status' => Status::ACTIVE->value])
            ->getResult();

        return array_map(static fn (array $row): array => ['especeBonus' => $row[0], 'personnages' => (int) $row['personnages']], $rows);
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
            $alias . '.secret' => [
                OrderBy::ASC => [$alias . '.secret' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.secret' => OrderBy::DESC],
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
