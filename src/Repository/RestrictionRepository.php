<?php

declare(strict_types=1);

namespace App\Repository;

class RestrictionRepository extends BaseRepository
{
    /** @return array<int, \App\Entity\Restriction> */
    public function findAllOrderedByLabel(): array
    {
        /** @var array<int, \App\Entity\Restriction> */
        return $this->findBy([], ['label' => 'ASC']);
    }

    /**
     * Valeurs proposées aux utilisateurs, dans l'ordre d'affichage : les actives, plus celles déjà choisies.
     *
     * @param array<int, \App\Entity\Restriction> $dejaChoisies
     */
    public function createProposeesQueryBuilder(array $dejaChoisies = []): \Doctrine\ORM\QueryBuilder
    {
        $qb = $this->createQueryBuilder('r')->where('r.actif = true');
        if ([] !== $dejaChoisies) {
            $qb->orWhere('r IN (:dejaChoisies)')->setParameter('dejaChoisies', $dejaChoisies);
        }

        return $qb->orderBy('r.ordre', 'ASC')->addOrderBy('r.label', 'ASC');
    }

    /**
     * Toute la liste, dans l'ordre d'affichage, avec le nombre d'utilisateurs de chaque valeur.
     *
     * @return list<array{0: \App\Entity\Restriction, nombre: int}>
     */
    public function findAllAvecNombre(): array
    {
        /** @var list<array{0: \App\Entity\Restriction, nombre: int}> */
        return $this
            ->createQueryBuilder('r')
            ->select('r', 'COUNT(u.id) AS nombre')
            ->leftJoin('r.users', 'u')
            ->groupBy('r.id')
            ->orderBy('r.ordre', 'ASC')
            ->addOrderBy('r.label', 'ASC')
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
    public function reporterChoix(\App\Entity\Restriction $source, \App\Entity\Restriction $cible): int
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
