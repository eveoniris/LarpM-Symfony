<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Restriction;
use App\Service\OrderBy;
use Doctrine\ORM\QueryBuilder;

// @mago-expect lint:too-many-methods
/**
 * @extends BaseRepository<Restriction>
 */
class RestrictionRepository extends BaseRepository
{
    /** @return array<int, Restriction> */
    public function findAllOrderedByLabel(): array
    {
        /** @var array<int, Restriction> */
        return $this->findBy([], ['label' => 'ASC']);
    }

    /**
     * Valeurs proposées aux utilisateurs, dans l'ordre d'affichage : les actives, plus celles déjà choisies.
     *
     * @param array<int, Restriction> $dejaChoisies
     */
    public function createProposeesQueryBuilder(array $dejaChoisies = []): QueryBuilder
    {
        $qb = $this->createQueryBuilder('r')->where('r.actif = true');
        if ([] !== $dejaChoisies) {
            $qb->orWhere('r IN (:dejaChoisies)')->setParameter('dejaChoisies', $dejaChoisies);
        }

        return $this->trierParSection($qb);
    }

    /** Liste de gestion paginée, dans l'ordre d'affichage tant qu'aucune colonne n'est demandée au tri. */
    public function createListeQueryBuilder(): QueryBuilder
    {
        return $this->trierParSection($this->createQueryBuilder($this->alias), $this->alias);
    }

    /**
     * Nombre d'utilisateurs de chaque valeur.
     *
     * @return array<int, int> indexé par id de restriction
     */
    public function nombresUtilisateurs(): array
    {
        $nombres = $this->getEntityManager()->getConnection()->fetchAllKeyValue('SELECT restriction_id, COUNT(*) FROM user_has_restriction GROUP BY restriction_id');

        return array_map(intval(...), $nombres);
    }

    /** @return array<int|string, string|array<string, mixed>|null> */
    public function searchAttributes(?string $alias = null, bool $withAlias = true): array
    {
        $alias ??= $this->alias;

        return [self::SEARCH_ALL, $alias . '.label', $alias . '.categorie'];
    }

    /** @return array<string, string> */
    public function translateAttributes(): array
    {
        return [
            ...parent::translateAttributes(),
            'label' => $this->translator->trans('Libellé', domain: 'repository'),
            'categorie' => $this->translator->trans('Catégorie', domain: 'repository'),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public function sortAttributes(?string $alias = null): array
    {
        $alias ??= $this->alias;
        $tris = parent::sortAttributes($alias);
        foreach (['label', 'categorie', 'ordre', 'actif'] as $champ) {
            $tris[$champ] = [
                OrderBy::ASC => [$alias . '.' . $champ => OrderBy::ASC],
                OrderBy::DESC => [$alias . '.' . $champ => OrderBy::DESC],
            ];
        }

        return $tris;
    }

    /**
     * Ordre d'affichage : « Aucune » en tête, les sections (catégories) selon leur plus petit ordre, les valeurs sans
     * catégorie, « Autre » à la fin. Dans une section, les valeurs sont triées par ordre alphabétique.
     */
    private function trierParSection(QueryBuilder $qb, string $alias = 'r'): QueryBuilder
    {
        return $qb
            ->addSelect(sprintf(
                "CASE WHEN %1\$s.code = '%2\$s' THEN 0 WHEN %1\$s.code = '%3\$s' THEN 3 WHEN %1\$s.categorie IS NULL THEN 2 ELSE 1 END AS HIDDEN rang",
                $alias,
                Restriction::CODE_AUCUNE,
                Restriction::CODE_AUTRE,
            ))
            ->addSelect(sprintf('(SELECT MIN(section.ordre) FROM %s section WHERE section.categorie = %s.categorie) AS HIDDEN ordreSection', Restriction::class, $alias))
            ->orderBy('rang', 'ASC')
            ->addOrderBy('ordreSection', 'ASC')
            ->addOrderBy($alias . '.categorie', 'ASC')
            ->addOrderBy($alias . '.label', 'ASC');
    }

    /**
     * Toute la liste, dans l'ordre d'affichage, avec le nombre d'utilisateurs de chaque valeur.
     *
     * @return list<array{0: Restriction, nombre: int}>
     */
    public function findAllAvecNombre(): array
    {
        /** @var list<array{0: Restriction, nombre: int}> */
        return $this
            ->trierParSection($this->createQueryBuilder('r')->select('r', 'COUNT(u.id) AS nombre')->leftJoin('r.users', 'u')->groupBy('r.id'))
            ->getQuery()
            ->getResult();
    }

    /** @return list<string> */
    public function findCategories(): array
    {
        /** @var list<string> */
        return $this
            ->createQueryBuilder('r')
            ->select('DISTINCT r.categorie')
            ->where('r.categorie IS NOT NULL')
            ->orderBy('r.categorie', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();
    }

    /**
     * Reporte les choix de $source sur $cible (sans doublon) puis retire $source de tous les utilisateurs.
     *
     * @return int nombre d'utilisateurs reportés
     */
    public function reporterChoix(Restriction $source, Restriction $cible): int
    {
        $connection = $this->getEntityManager()->getConnection();
        $reportes =
            (int) $connection->executeStatement('INSERT IGNORE INTO user_has_restriction (user_id, restriction_id) SELECT user_id, :cible FROM user_has_restriction WHERE restriction_id = :source', [
                'cible' => $cible->getId(),
                'source' => $source->getId(),
            ]);
        $connection->executeStatement('DELETE FROM user_has_restriction WHERE restriction_id = :source', ['source' => $source->getId()]);

        return $reportes;
    }

    /**
     * GN qui fige les restrictions de l'utilisateur : inscrit, verrouillé et pas encore terminé (GN sans date = en cours).
     * Une première saisie reste toujours possible, le gel ne s'applique qu'après une confirmation.
     *
     * @return string|null libellé du GN, null si l'utilisateur peut modifier
     */
    public function gnQuiFige(\App\Entity\User $user): ?string
    {
        if (null === $user->getRestrictionsSaisiesLe()) {
            return null;
        }

        $label = $this->getEntityManager()->getConnection()->fetchOne("SELECT g.label FROM participant p JOIN gn g ON g.id = p.gn_id
              WHERE p.user_id = :user AND g.date_verrouillage IS NOT NULL AND g.date_verrouillage <= NOW()
                AND COALESCE(g.date_fin, g.date_debut, '9999-12-31') >= NOW()
              ORDER BY g.date_verrouillage LIMIT 1", ['user' => $user->getId()]);

        return false === $label ? null : (string) $label;
    }
}
