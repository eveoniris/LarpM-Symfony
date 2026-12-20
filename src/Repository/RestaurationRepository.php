<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Restauration;
use App\Entity\Restriction;

/**
 * LarpManager\Repository\RestaurationRepository.
 *
 * @author kevin
 *
 * @extends BaseRepository<Restauration>
 */
class RestaurationRepository extends BaseRepository
{
    /** autre_a_preciser : la nature exacte est envoyée par mail à la gestion ; a_confirmer : restrictions jamais confirmées. */
    public const array ENTETE_EXPORT_USERS = ['nom', 'prenom', 'restriction', 'quantite', 'autre_a_preciser', 'a_confirmer'];

    /**
     * Lignes de l'export CSV des personnes inscrites au lieu de restauration, dans l'ordre de ENTETE_EXPORT_USERS.
     *
     * @return iterable<list<int|string|null>>
     */
    public function lignesExportUsers(Restauration $restauration): iterable
    {
        foreach ($this->getUsersByGn($restauration) as $usersDuGn) {
            foreach ($usersDuGn['users'] as $user) {
                yield [
                    $user['etatCivil']['nom'],
                    $user['etatCivil']['prenom'],
                    implode(' - ', $user['restrictions']),
                    $user['quantite'],
                    $user['autre'] ? 'oui' : 'non',
                    $user['aConfirmer'] ? 'oui' : 'non',
                ];
            }
        }
    }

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
     * « Autre » est signalée (autre = true) : sa nature exacte arrive par mail à la gestion.
     *
     * @return array<int, array{gn: array{label: string}, restrictions: list<array{label: string, total: int, autre: bool}>}>
     */
    public function getRestrictionsByGn(Restauration $restauration): array
    {
        /** @var list<array{gn_id: int|string, gn: string, restriction: string, code: string|null, total: int|string}> $lignes */
        $lignes = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<SQL
                    SELECT gn.id                     AS gn_id,
                           gn.label                  AS gn,
                           r.label                   AS restriction,
                           r.code                    AS code,
                           COUNT(DISTINCT p.user_id) AS total
                    FROM participant_has_restauration phr
                             INNER JOIN participant p ON p.id = phr.participant_id
                             INNER JOIN gn ON gn.id = p.gn_id
                             INNER JOIN user_has_restriction uhr ON uhr.user_id = p.user_id
                             INNER JOIN restriction r ON r.id = uhr.restriction_id AND (r.code IS NULL OR r.code <> 'AUCUNE')
                    WHERE phr.restauration_id = :restauration
                    GROUP BY gn.id, gn.label, r.id, r.label, r.code
                    ORDER BY gn.id DESC, r.label
                    SQL,
                ['restauration' => $restauration->getId()],
            );

        $parGn = [];
        foreach ($lignes as $ligne) {
            $gnId = (int) $ligne['gn_id'];
            $parGn[$gnId] ??= ['gn' => ['label' => $ligne['gn']], 'restrictions' => []];
            $parGn[$gnId]['restrictions'][] = ['label' => $ligne['restriction'], 'total' => (int) $ligne['total'], 'autre' => Restriction::CODE_AUTRE === $ligne['code']];
        }

        return $parGn;
    }

    /**
     * Personnes inscrites au lieu de restauration, par GN, avec ou sans restriction alimentaire.
     * autre : a coché « Autre » (précision par mail à la gestion) ; aConfirmer : n'a pas encore confirmé ses restrictions.
     *
     * @return array<int, array{gn: array{label: string}, users: array<int, array{id: int, etatCivil: array{nom: string|null, prenom: string|null}, restrictions: list<string>, quantite: int, autre: bool, aConfirmer: bool}>}>
     */
    public function getUsersByGn(Restauration $restauration): array
    {
        /** @var list<array{gn_id: int|string, gn: string, user_id: int|string, nom: string|null, prenom: string|null, restriction: string|null, code: string|null, a_confirmer: int|string, quantite: int|string}> $lignes */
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
                           r.code                 AS code,
                           u.restrictions_saisies_le IS NULL AS a_confirmer,
                           COUNT(DISTINCT phr.id) AS quantite
                    FROM participant_has_restauration phr
                             INNER JOIN participant p ON p.id = phr.participant_id
                             INNER JOIN gn ON gn.id = p.gn_id
                             INNER JOIN user u ON u.id = p.user_id
                             LEFT JOIN etat_civil ec ON ec.id = u.etat_civil_id
                             LEFT JOIN user_has_restriction uhr ON uhr.user_id = u.id
                             LEFT JOIN restriction r ON r.id = uhr.restriction_id AND (r.code IS NULL OR r.code <> 'AUCUNE')
                    WHERE phr.restauration_id = :restauration
                    GROUP BY gn.id, gn.label, u.id, ec.nom, ec.prenom, u.restrictions_saisies_le, r.id, r.label, r.code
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
                'autre' => false,
                'aConfirmer' => (bool) $ligne['a_confirmer'],
            ];
            if (Restriction::CODE_AUTRE === $ligne['code']) {
                $parGn[$gnId]['users'][$userId]['autre'] = true;
            }
            if (null !== $ligne['restriction']) {
                $parGn[$gnId]['users'][$userId]['restrictions'][] = $ligne['restriction'];
            }
        }

        return $parGn;
    }
}
