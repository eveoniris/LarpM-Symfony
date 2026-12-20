<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OrderBy;
use App\Service\PagerService;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\Proxy;
use Generator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @template-covariant T of object
 *
 * @extends ServiceEntityRepository<T>
 *
 * @method T|null find($id, $lockMode = null, $lockVersion = null)
 * @method T|null findOneBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null)
 * @method T[]    findBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null, $limit = null, $offset = null)
 */
abstract class BaseRepository extends ServiceEntityRepository
{
    public const SEARCH_ALL = '*';
    public const SEARCH_NOONE = '';

    public const ITERATE_EXPORT = 'export';
    public const ITERATE_EXPORT_HEADER = 'export_header';
    public const ITERATE_OBJECT = 'object';
    public const ITERATE_ARRAY = 'array';

    protected string $alias;

    public function __construct(
        ManagerRegistry $registry,
        protected OrderBy $orderBy,
        protected readonly RequestStack $requestStack,
        protected readonly TranslatorInterface $translator,
        protected readonly EntityManagerInterface $entityManager,
    ) {
        /** @var class-string<T> $entityClass */
        $entityClass = static::getEntityClass();
        parent::__construct($registry, $entityClass);
        $this->alias = static::getEntityAlias();
    }

    public static function getEntityClass(): string
    {
        return str_replace(['Repository', '\\\\'], ['', '\Entity\\'], static::class);
    }

    public static function getEntityAlias(): string
    {
        return strtolower(str_replace(['App\Repository\\', 'Repository'], ['', ''], static::class));
    }

    /**
     * @return array<int, object>
     */
    public function findAll(): array
    {
        return $this->findBy([], ['label' => 'ASC']);
    }

    public function findIterable(
        AbstractQuery|QueryBuilder|null $query = null,
        int $batchSize = 100,
        ?string $alias = null,
        string $iterableMode = self::ITERATE_EXPORT_HEADER,
    ): Generator {
        $alias ??= static::getEntityAlias();
        $query ??= $this->createQueryBuilder($alias);

        if ($query instanceof QueryBuilder) {
            $this->addOrderBy($query);
            $query = $query->getQuery();
        }

        $i = 0;
        $hydratationMode = static::ITERATE_ARRAY === $iterableMode
            ? AbstractQuery::HYDRATE_ARRAY
            : AbstractQuery::HYDRATE_OBJECT;
        /** @var object $iterable */
        foreach ($query->toIterable(hydrationMode: $hydratationMode) as $iterable) {
            if (\in_array($iterableMode, [static::ITERATE_EXPORT, static::ITERATE_EXPORT_HEADER], true) && method_exists($iterable, 'getExportValue')) {
                if (static::ITERATE_EXPORT_HEADER === $iterableMode && 0 === $i) {
                    yield array_keys($iterable->getExportValue());
                }
                yield $iterable->getExportValue();
                ++$i;
                continue;
            }

            if (0 === (++$i % $batchSize)) {
                flush();
                $this->entityManager->flush();
                $this->entityManager->clear();
            }

            yield $iterable;
        }

        flush();
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    public function addOrderBy(
        Query|QueryBuilder|null $query = null,
        ?OrderBy $orderBy = null,
        ?string $alias = null,
    ): Query|QueryBuilder {
        $orderBy ??= $this->orderBy;
        $alias ??= static::getEntityAlias();
        $query ??= $this->createQueryBuilder($alias);

        if (!$query instanceof QueryBuilder) {
            return $query;
        }

        $sortAttributes = $this->sortAttributes($alias);

        // Tri multiple demandé : seules les clés déclarées dans sortAttributes() sont retenues, et l'on trie toujours
        // par l'expression déclarée, jamais par la chaîne reçue.
        // Si aucune clé demandée n'est déclarée (ex. colonne non triable), on retombe sur le tri par défaut du
        // contrôleur plutôt que de laisser la requête sans ORDER BY.
        foreach ([$orderBy->getOrders(), $orderBy->getDefaultOrders()] as $orders) {
            $applied = false;
            foreach ($orders as $by => $sort) {
                $key = $this->resolveSortKey((string) $by, $alias);
                if (null === $key) {
                    continue;
                }

                $this->addDeclaredOrder($query, $key, OrderBy::DESC === $sort ? OrderBy::DESC : OrderBy::ASC, $alias);
                $applied = true;
            }

            if ($applied) {
                return $query;
            }
        }

        // Tri demandé mais inexploitable et aucun tri par défaut utilisable : pas d'ORDER BY (comportement inchangé)
        if (!empty($orderBy->getOrders())) {
            return $query;
        }

        // Tri simple (ancien fonctionnement)
        if ($orderBy->getOrderBy() && null !== ($key = $this->resolveSortKey($orderBy->getOrderBy(), $alias))) {
            $query->resetDQLPart('orderBy');
            $this->addDeclaredOrder($query, $key, $orderBy->getSort(), $alias);

            return $query;
        }

        // Default order : première clé métier (label, nom, titre...) d'abord, « id » en dernier comme départage stable
        if (isset($sortAttributes['id'])) {
            $idSort = $sortAttributes['id'];
            unset($sortAttributes['id']);
            $sortAttributes['id'] = $idSort;
        }

        $asAttributes = $this->searchAttributesAs($alias);
        foreach ($sortAttributes as $sortDefinitions) {
            $attributeSort = $sortDefinitions[$orderBy->getSort()];
            $attribute = key($attributeSort);
            $query->addOrderBy($attribute, current($attributeSort));

            // handle aliased fields with possible HIDDEN keyword
            foreach ([$attribute, 'HIDDEN ' . $attribute] as $attr) {
                if (!isset($asAttributes[$attr])) {
                    continue;
                }

                $query->addSelect($asAttributes[$attr] . ' AS ' . $attr);
            }
        }

        return $query;
    }

    /**
     * Retrouve la clé de sortAttributes() correspondant à un tri demandé (paramètre order_by, tri par défaut d'un
     * contrôleur). Sont acceptés, sans tenir compte de la casse : la clé elle-même, la clé avec ou sans l'alias de
     * l'entité, et l'expression déclarée pour cette clé. Toute autre valeur renvoie null.
     */
    public function resolveSortKey(string $by, ?string $alias = null): ?string
    {
        $alias ??= $this->alias;
        $sortAttributes = $this->sortAttributes($alias);
        $wanted = strtolower(trim($by));
        if ('' === $wanted) {
            return null;
        }

        $prefix = strtolower($alias) . '.';

        // 1. Clé exacte, puis clé avec ou sans alias de l'entité
        foreach (array_keys($sortAttributes) as $key) {
            $key = (string) $key;
            $lowerKey = strtolower($key);
            if ($wanted === $lowerKey || $wanted === $prefix . $lowerKey || $prefix . $wanted === $lowerKey) {
                return $key;
            }
        }

        // 2. Expression déclarée (ex. « user.username » pour la clé « username »)
        foreach ($sortAttributes as $key => $definitions) {
            if (!\is_array($definitions)) {
                continue;
            }

            foreach ([OrderBy::ASC, OrderBy::DESC] as $direction) {
                if (!\is_array($definitions[$direction] ?? null)) {
                    continue;
                }

                $expression = strtolower((string) key($definitions[$direction]));
                if ($wanted === $expression || $prefix . $wanted === $expression) {
                    return (string) $key;
                }
            }
        }

        return null;
    }

    /**
     * Retrouve l'entrée de searchAttributes() correspondant au type de recherche demandé (paramètre t ou searchType).
     * Sont acceptés, sans tenir compte de la casse : l'entrée elle-même, l'entrée sans son « AS alias » (valeur envoyée
     * par le formulaire), son alias (sans HIDDEN) et le nom du champ sans l'alias de l'entité. Renvoie l'entrée déclarée,
     * ou null si la valeur ne correspond à rien.
     */
    public function resolveSearchAttribute(string $type, ?string $alias = null): ?string
    {
        $alias ??= $this->alias;
        $wanted = strtolower(trim($type));
        if ('' === $wanted) {
            return null;
        }

        $prefix = strtolower($alias) . '.';

        foreach ($this->searchAttributes($alias) as $key => $value) {
            $entry = \is_string($key) ? $key : $value;
            if (!\is_string($entry) || \in_array($entry, [self::SEARCH_ALL, self::SEARCH_NOONE], true)) {
                continue;
            }

            $whereName = strtolower($this->getAttributeWhereName($entry));
            $candidates = [strtolower($entry), $whereName];

            if ($this->isAs($entry)) {
                $asName = strtolower((string) $this->getAttributeAsName($entry));
                $candidates[] = $asName;
                $candidates[] = trim((string) preg_replace('/^hidden\s+/', replacement: '', subject: $asName));
            }

            if (str_starts_with($whereName, $prefix)) {
                $candidates[] = substr($whereName, \strlen($prefix));
            }

            if (\in_array($wanted, $candidates, strict: true)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Ajoute au tri l'expression déclarée dans sortAttributes() pour la clé donnée, avec la sélection de l'alias
     * (éventuellement HIDDEN) quand l'expression en dépend.
     */
    private function addDeclaredOrder(QueryBuilder $query, string $key, string $sort, string $alias): void
    {
        $sort = OrderBy::DESC === $sort ? OrderBy::DESC : OrderBy::ASC;
        $definition = $this->sortAttributes($alias)[$key][$sort] ?? null;
        if (!\is_array($definition) || [] === $definition) {
            return;
        }

        $expression = (string) key($definition);

        // Champ calculé déclaré dans searchAttributes() avec « AS » : il faut le sélectionner pour pouvoir trier dessus
        if (!str_contains($key, '.')) {
            $asAttributes = $this->searchAttributesAs($alias);
            foreach ([$key, $expression, 'HIDDEN ' . $key, 'HIDDEN ' . $expression] as $attr) {
                if (!isset($asAttributes[$attr])) {
                    continue;
                }

                $query->addSelect($asAttributes[$attr] . ' AS ' . $attr);
                break;
            }
        }

        $query->addOrderBy($expression, $sort);
    }

    /**
     * Get an aliased attribute and return field name
     * exemple :
     * "table.attribute_name AS UserId" will return "attribute_name"
     * "table.attribute_name" will return "attribute_name"
     * "attribute_name As UserId" will return "attribute_name"
     * "attribute_name" will return "attribute_name".
     */
    public function getAttributeName(string $aliased): string
    {
        $upper = strtoupper($aliased);
        $asPos = strrpos($upper, ' AS ');
        $dotPos = strrpos($upper, '.') ?: 0;
        $len = \strlen($aliased);
        $subOffset = $dotPos ? $dotPos + 1 : 0;
        $subLength = $asPos ? $len - $asPos + 5 : null;

        return trim(substr($aliased, $subOffset, $subLength));
    }

    /**
     * @return array<string, mixed>
     */
    public function sortAttributes(?string $alias = null): array
    {
        $alias ??= $this->alias;

        return [
            'id' => [
                OrderBy::ASC => [$alias . '.id' => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.id' => OrderBy::DESC],
            ],
        ];
    }

    /**
     * Return all alias of searchAttributes
     * Alias is the key, Atribute is the value.
     *
     * @return array<string, string>
     */
    public function searchAttributesAs(?string $alias = null): array
    {
        $asAttributes = [];

        foreach ($this->searchAttributes($alias) as $attribute) {
            if (!is_string($attribute)) {
                continue;
            }

            if (!$this->isAs($attribute)) {
                continue;
            }

            $value = $this->getAttributeAsName($attribute);

            $asAttributes[$value] = $this->getAttributeWhereName($attribute);
        }

        return $asAttributes;
    }

    /**
     * @return array<int|string, string|array<string, mixed>|null>
     */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        return [
            self::SEARCH_ALL,
        ];
    }

    public function isAs(string $attribute): bool
    {
        return str_contains(strtoupper($attribute), ' AS ');
    }

    /**
     * Get an attribute or an aliased attribute and return the alias
     * Exemple :
     * "table.attribute_name AS UserId" will return "UserId"
     * "table.attribute_name" will return "attribute_name"
     * "attribute_name As UserId" will return "UserId"
     * "attribute_name" will return "attribute_name".
     */
    public function getAttributeAsName(string $aliased): ?string
    {
        $upper = strtoupper($aliased);
        $asPos = strrpos($upper, ' AS ');
        if (false !== $asPos) {
            return trim(substr($aliased, $asPos + 4));
        }

        $dotPos = strrpos($upper, '.');
        if (false !== $dotPos) {
            return trim(substr($aliased, $dotPos + 1));
        }

        return trim($aliased);
    }

    /**
     * Get an attribute or an aliased attribute and return the attribute with path without alias
     * Exemple :
     * "table.attribute_name AS UserId" will return "table.attribute_name"
     * "table.attribute_name" will return "table.attribute_name"
     * "attribute_name As UserId" will return "attribute_name"
     * "attribute_name" will return "attribute_name".
     */
    public function getAttributeWhereName(string $aliased): string
    {
        $upper = strtoupper($aliased);
        $asPos = strrpos($upper, ' AS ');

        return trim(substr($aliased, 0, $asPos > 0 ? $asPos : null));
    }

    /** @return Paginator<object> */
    public function findPaginated(
        int $page,
        int $limit = 10,
        string $orderby = 'id',
        string $orderdir = 'ASC',
        string $where = '',
    ): Paginator {
        $limit = min(10, $limit);
        $page = max(1, $page);
        $alias = static::getEntityAlias();
        $orderdir = 'ASC' === $orderdir ? 'ASC' : 'DESC';

        $queryBase = $this
            ->createQueryBuilder($alias)
            // ->where($where)
            ->orderBy($alias . '.' . $orderby . ' ' . $orderdir . ',' . $alias . '.id', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult(($page * $limit) - $limit);

        if (!empty($where) && '' != $where) {
            $queryBase->where($where);
        }
        $query = $queryBase->getQuery();

        return new Paginator($query);
    }

    /**
     * @param array<string, mixed>       $criteria
     * @param array<string, string>|null $orderBy
     *
     * @return Paginator<object>
     */
    public function findPaginatedBy(
        array $criteria,
        ?array $orderBy = null,
        ?int $limit = null,
        ?int $page = null,
    ): Paginator {
        $limit = min(10, $limit);
        $page = max(1, $page);
        $alias = static::getEntityAlias();
        $orderdir = $this->orderBy->getSort();

        $qb = $this->createQueryBuilder($alias);

        foreach ($criteria as $field => $value) {
            $qb->andWhere("{$alias}.{$field} = :{$field}")->setParameter($field, $value);
        }

        $qb->setMaxResults($limit)->setFirstResult(($page * $limit) - $limit);

        if (!empty($orderBy)) {
            foreach ($orderBy as $field => $direction) {
                $qb->addOrderBy("{$alias}.{$field}", $direction);
            }
        }

        return new Paginator($qb->getQuery());
    }

    /**
     * @return array<int, string>
     */
    public function getColumnNames(): array
    {
        return $this->getEntityManager()->getClassMetadata(static::getEntityClass())->getColumnNames();
    }

    /**
     * @return array<int, string>
     */
    public function getFieldNames(): array
    {
        return $this->getEntityManager()->getClassMetadata(static::getEntityClass())->getFieldNames();
    }

    /**
     * @param array<string, string>                  $orderBy
     * @param array<int, mixed>|array<string, mixed> $criterias
     *
     * @return Paginator<object>
     */
    public function getPaginator(
        ?QueryBuilder $qb = null,
        int $limit = 25,
        int $page = 1,
        array $orderBy = [],
        ?string $alias = null,
        array $criterias = [],
    ): Paginator {
        $alias ??= static::getEntityAlias();
        $limit = min(100, max(1, $limit));
        $offset = max(1, $page);
        $qb ??= $this->createQueryBuilder($alias);

        if (!empty($orderBy)) {
            foreach ($orderBy as $field => $direction) {
                $qb->addOrderBy($field, $direction);
            }
        }

        $qb->setFirstResult(($offset - 1) * $limit)->setMaxResults($limit);

        if (!empty($criterias)) {
            foreach ($criterias as $criteria) {
                $qb->addCriteria($criteria);
            }
        }

        return new Paginator($qb);
    }

    public function hasField(string $field): bool
    {
        return $this->getEntityManager()->getClassMetadata(static::getEntityClass())->hasField($field);
    }

    /**
     * Check if class is an Entity.
     */
    public function isEntity(string|object $class): bool
    {
        if (\is_object($class)) {
            $class = $class instanceof Proxy ? (get_parent_class($class) ?: $class::class) : $class::class;
        }

        return !$this->getEntityManager()->getMetadataFactory()->isTransient($class);
    }

    /** @return Paginator<object> */
    public function searchPaginated(
        PagerService $pageRequest,
        ?QueryBuilder $queryBuilder = null,
        bool $fetchJoinCollection = false,
    ): Paginator {
        $query = $this->search($pageRequest->getSearchValue(), $pageRequest->getSearchType(), $pageRequest->getOrderBy(), $this->getAlias(), $queryBuilder)->getQuery();

        //  $query->setHydrationMode(Query::HYDRATE_SCALAR);

        return $this->findPaginatedQuery($query, $pageRequest->getLimit(), $pageRequest->getPage(), $fetchJoinCollection);
    }

    /**
     * @param mixed                                                           $search     a value to filter results who's "like" it
     * @param string|array<int|string, string|array<string, mixed>|null>|null $attributes Entity's attributes to search on
     * @param OrderBy|null                                                    $orderBy    custom orderBy if not from the Request
     * @param string|null                                                     $alias      the query alias for a specific one
     */
    public function search(
        mixed $search = null,
        string|array|null $attributes = self::SEARCH_NOONE,
        ?OrderBy $orderBy = null,
        ?string $alias = null,
        ?QueryBuilder $query = null,
    ): QueryBuilder {
        $attributes ??= self::SEARCH_NOONE;
        $orderBy ??= $this->orderBy;
        $alias ??= static::getEntityAlias();
        $query ??= $this->createQueryBuilder($alias);
        // Order only if allowed and if exists
        $this->addOrderBy($query, $orderBy, $alias);
        // Any search to perform ?
        if (empty($search) || self::SEARCH_NOONE === $attributes) {
            return $query;
        }

        $searchAttributes = $this->searchAttributes($alias);
        if (empty($attributes) || self::SEARCH_ALL === $attributes) {
            if (empty($searchAttributes)) {
                return $query;
            }

            foreach ([self::SEARCH_NOONE, self::SEARCH_ALL] as $keyToClean) {
                if (isset($searchAttributes[$keyToClean])) {
                    unset($searchAttributes[$keyToClean]);
                }

                $keyOfValue = array_search($keyToClean, $searchAttributes, true);
                if (false !== $keyOfValue) {
                    unset($searchAttributes[$keyOfValue]);
                }
            }

            $attributes = $searchAttributes;
        }

        // Un type de recherche inconnu est ignoré (aucun filtre)
        if (\is_string($attributes)) {
            $attributes = [$attributes];
        }

        $asOne = false;
        $orWhere = [];
        foreach ($attributes as $attribute => $label) {
            // if attribute is without label
            if (\is_int($attribute)) {
                $attribute = $label;
            }

            if (!is_string($attribute)) {
                continue;
            }

            // Seule une entrée déclarée dans searchAttributes() est utilisée, jamais la chaîne reçue
            $declared = $this->resolveSearchAttribute($attribute, $alias);
            if (null === $declared) {
                continue;
            }

            $asOne = true;

            $attributeAliased = $declared;
            if (!str_contains($declared, '.')) {
                $attributeAliased = $alias . '.' . $declared;
            }

            $attributeAliased = $this->getAttributeWhereName($attributeAliased);

            $orWhere[] = $attributeAliased . ' LIKE :value';
        }
        if (!empty($orWhere)) {
            $query->andWhere(implode(' OR ', $orWhere));
        }

        return $asOne ? $query->setParameter('value', '%' . $search . '%') : $query;
    }

    public function getAlias(): string
    {
        return $this->alias;
    }

    /**
     * @return $this
     */
    public function setAlias(string $alias): self
    {
        $this->alias = $alias;

        return $this;
    }

    /** @return Paginator<object> */
    public function findPaginatedQuery(
        Query $query,
        ?int $limit = null,
        ?int $offset = null,
        bool $fetchJoinCollection = false,
    ): Paginator {
        $limit = min(100, max(1, $limit));
        $offset = max(1, $offset);

        $query->setMaxResults($limit)->setFirstResult(($offset - 1) * $limit);

        return new Paginator($query, $fetchJoinCollection);
    }

    public function translateAttribute(string $attribute): string
    {
        $baseName = $this->getAttributeName($attribute);
        $aliasName = $this->getAttributeAsName($attribute);

        if (isset($this->translateAttributes()[$aliasName])) {
            return $this->translateAttributes()[$aliasName];
        }

        if (!isset($this->translateAttributes()[$attribute]) && isset($this->translateAttributes()[$baseName])) {
            $attribute = $baseName;
        }

        return $this->translateAttributes()[$attribute] ?? $attribute;
    }

    /**
     * @return array<string, string>
     */
    public function translateAttributes(): array
    {
        return [
            self::SEARCH_ALL => $this->translator->trans('Tout critère', domain: 'repository'),
            self::SEARCH_NOONE => $this->translator->trans('Aucun', domain: 'repository'),
            'id' => $this->translator->trans('Id', domain: 'repository'),
        ];
    }
}
