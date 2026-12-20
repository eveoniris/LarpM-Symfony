<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Classe;
use App\Service\OrderBy;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\QueryBuilder;

/**
 * @extends BaseRepository<Classe>
 */
class ClasseRepository extends BaseRepository
{
    /** @return array<int, Classe> */
    public function findAll(): array
    {
        /** @var array<int, Classe> */
        return $this->findBy([], ['label_masculin' => 'ASC']);
    }

    /** Classe désignée par son libellé masculin (insensible à la casse), plutôt que par son identifiant en base. */
    public function findOneByLabel(string $label): ?Classe
    {
        $classe = $this
            ->createQueryBuilder('c')
            ->where('LOWER(c.label_masculin) = :label')
            ->setParameter('label', mb_strtolower($label))
            ->orderBy('c.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $classe instanceof Classe ? $classe : null;
    }

    /** @param string|array<int|string, string|array<string, mixed>|null>|null $attributes */
    public function search(
        mixed $search = null,
        string|array|null $attributes = self::SEARCH_NOONE,
        ?OrderBy $orderBy = null,
        ?string $alias = null,
        ?QueryBuilder $query = null,
    ): QueryBuilder {
        $alias ??= static::getEntityAlias();
        $orderBy ??= $this->orderBy;

        if ('creation' === $attributes) {
            $query = $this->createQueryBuilder($alias);
            $this->addOrderBy($query, $orderBy, $alias);

            return $this->creation($query, filter_var($search, \FILTER_VALIDATE_BOOLEAN));
        }

        $query ??= $this->createQueryBuilder($alias);
        $query->leftJoin($alias . '.competenceFamilyFavorites', 'cfv')->addSelect('cfv');
        $query->leftJoin($alias . '.competenceFamilyNormales', 'cfn')->addSelect('cfn');
        $query->leftJoin($alias . '.competenceFamilyCreations', 'cfc')->addSelect('cfc');

        return parent::search($search, $attributes, $orderBy, $alias, $query);
    }

    public function creation(QueryBuilder $query, bool $creation): QueryBuilder
    {
        $query->andWhere($this->alias . '.creation = :value');

        return $query->setParameter('value', $creation);
    }

    /** @return array<int, string> */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= static::getEntityAlias();

        return [
            self::SEARCH_ALL,
            $alias . '.label_masculin',
            $alias . '.label_feminin',
            $alias . '.description',
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public function sortAttributes(?string $alias = null): array
    {
        $alias ??= static::getEntityAlias();

        return [
            ...parent::sortAttributes($alias),
            $alias . '.label_masculin' => [
                OrderBy::ASC => [$alias . '.label_masculin' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.label_masculin' => OrderBy::DESC],
            ],
            $alias . '.label_feminin' => [
                OrderBy::ASC => [$alias . '.label_feminin' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.label_feminin' => OrderBy::DESC],
            ],
            $alias . '.description' => [
                OrderBy::ASC => [$alias . '.description' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.description' => OrderBy::DESC],
            ],
            'creation' => [
                OrderBy::ASC => [$alias . '.creation' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.creation' => OrderBy::DESC],
            ],
        ];
    }

    /**
     * Trouve toutes les classes disponibles à la création d'un personnage.
     */
    /** @return list<Classe> */
    public function findAllCreation(): array
    {
        return $this->getEntityManager()->createQuery('SELECT DISTINCT c FROM App\Entity\Classe c WHERE c.creation = true ORDER BY c.label_masculin ASC')->getResult();
    }

    /**
     * Find all classes ordered by label.
     *
     * @return ArrayCollection<int, Classe>
     */
    public function findAllOrderedByLabel()
    {
        return $this->getEntityManager()->createQuery('SELECT c FROM App\Entity\Classe c ORDER BY c.label_masculin ASC')->getResult();
    }

    /**
     * Returns a query builder to find all competences ordered by label.
     */
    public function getQueryBuilderFindAllOrderedByLabel(): QueryBuilder
    {
        return $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('c')
            ->from(Classe::class, 'c')
            ->addOrderBy('c.creation', 'DESC')
            ->addOrderBy('c.label_masculin')
            ->addOrderBy('c.label_feminin');
    }
}
