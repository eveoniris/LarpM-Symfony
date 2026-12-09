<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Restauration;

/**
 * LarpManager\Repository\RestaurationRepository.
 *
 * @author kevin
 */
class RestaurationRepository extends BaseRepository
{
    /**
     * Fourni la liste des restrictions alimentaires.
     */
    /** @return list<Restauration> */
    public function findAllOrderedByLabel(): array
    {
        $query = $this->getEntityManager()->createQuery('SELECT r FROM App\Entity\Restauration r ORDER BY r.label ASC');

        return $query->getResult();
    }

    /**
     * Quantité par restauration et par GN (le plus récent d'abord) : une personne peut en prendre plusieurs, par exemple
     * des cartes de boissons.
     *
     * @return array<int, list<array{gn: string, total: int}>> indexé par id de restauration
     */
    public function getNombreParGn(): array
    {
        /** @var list<array{restauration: int|string, gn: string, total: int|string}> $lignes */
        $lignes = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(<<<SQL
                SELECT phr.restauration_id              AS restauration,
                       gn.label                         AS gn,
                       COUNT(phr.id)                      AS total
                FROM participant_has_restauration phr
                         INNER JOIN participant p ON p.id = phr.participant_id
                         INNER JOIN gn ON gn.id = p.gn_id
                GROUP BY phr.restauration_id, gn.id, gn.label
                ORDER BY gn.id DESC
                SQL);

        $nombres = [];
        foreach ($lignes as $ligne) {
            $nombres[(int) $ligne['restauration']][] = ['gn' => $ligne['gn'], 'total' => (int) $ligne['total']];
        }

        return $nombres;
    }

    /**
     * Restrictions alimentaires des personnes inscrites au lieu de restauration, par GN, avec le nombre de personnes.
     *
     * @return array<int, array{gn: array{label: string}, restrictions: list<array{label: string, total: int}>}>
     */
    public function getRestrictionsByGn(Restauration $restauration): array
    {
        /** @var list<array{gn_id: int|string, gn: string, restriction: string, total: int|string}> $lignes */
        $lignes = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<SQL
                    SELECT gn.id                     AS gn_id,
                           gn.label                  AS gn,
                           r.label                   AS restriction,
                           COUNT(DISTINCT p.user_id) AS total
                    FROM participant_has_restauration phr
                             INNER JOIN participant p ON p.id = phr.participant_id
                             INNER JOIN gn ON gn.id = p.gn_id
                             INNER JOIN user_has_restriction uhr ON uhr.user_id = p.user_id
                             INNER JOIN restriction r ON r.id = uhr.restriction_id AND (r.code IS NULL OR r.code <> 'AUCUNE')
                    WHERE phr.restauration_id = :restauration
                    GROUP BY gn.id, gn.label, r.id, r.label
                    ORDER BY gn.id DESC, r.label
                    SQL,
                ['restauration' => $restauration->getId()],
            );

        $parGn = [];
        foreach ($lignes as $ligne) {
            $gnId = (int) $ligne['gn_id'];
            $parGn[$gnId] ??= ['gn' => ['label' => $ligne['gn']], 'restrictions' => []];
            $parGn[$gnId]['restrictions'][] = ['label' => $ligne['restriction'], 'total' => (int) $ligne['total']];
        }

        return $parGn;
    }

    /**
     * Personnes inscrites au lieu de restauration, par GN, avec ou sans restriction alimentaire.
     *
     * @return array<int, array{gn: array{label: string}, users: array<int, array{id: int, etatCivil: array{nom: string|null, prenom: string|null}, restrictions: list<string>, quantite: int}>}>
     */
    public function getUsersByGn(Restauration $restauration): array
    {
        /** @var list<array{gn_id: int|string, gn: string, user_id: int|string, nom: string|null, prenom: string|null, restriction: string|null, quantite: int|string}> $lignes */
        $lignes = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<SQL
                    SELECT gn.id                  AS gn_id,
                           gn.label               AS gn,
                           u.id                   AS user_id,
                           ec.nom,
                           ec.prenom,
                           r.label                AS restriction,
                           COUNT(DISTINCT phr.id) AS quantite
                    FROM participant_has_restauration phr
                             INNER JOIN participant p ON p.id = phr.participant_id
                             INNER JOIN gn ON gn.id = p.gn_id
                             INNER JOIN user u ON u.id = p.user_id
                             LEFT JOIN etat_civil ec ON ec.id = u.etat_civil_id
                             LEFT JOIN user_has_restriction uhr ON uhr.user_id = u.id
                             LEFT JOIN restriction r ON r.id = uhr.restriction_id AND (r.code IS NULL OR r.code <> 'AUCUNE')
                    WHERE phr.restauration_id = :restauration
                    GROUP BY gn.id, gn.label, u.id, ec.nom, ec.prenom, r.id, r.label
                    ORDER BY gn.id DESC, ec.nom, ec.prenom, u.id, r.label
                    SQL,
                ['restauration' => $restauration->getId()],
            );

        $parGn = [];
        foreach ($lignes as $ligne) {
            $gnId = (int) $ligne['gn_id'];
            $userId = (int) $ligne['user_id'];
            $parGn[$gnId] ??= ['gn' => ['label' => $ligne['gn']], 'users' => []];
            $parGn[$gnId]['users'][$userId] ??= [
                'id' => $userId,
                'etatCivil' => ['nom' => $ligne['nom'], 'prenom' => $ligne['prenom']],
                'restrictions' => [],
                'quantite' => (int) $ligne['quantite'],
            ];
            if (null !== $ligne['restriction']) {
                $parGn[$gnId]['users'][$userId]['restrictions'][] = $ligne['restriction'];
            }
        }

        return $parGn;
    }
}
