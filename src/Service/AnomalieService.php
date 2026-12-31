<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Personnage;
use App\Enum\AnomalieType;
use App\Repository\PersonnageRepository;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Calcule les anomalies des personnages vivants et remplace leur contenu dans la table personnage_anomalie.
 *
 * Anomalies « bas coût » en SQL (une requête chacune), anomalies de langues, potions, sorts et prières en PHP par lots
 * de personnages (même règle que la liste des personnages et que app:prieres:corriger).
 *
 * @phpstan-type Ligne array{personnage: int, code: AnomalieType, detail: string, attendu: ?int, reel: ?int}
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
// @mago-expect lint:too-many-methods
class AnomalieService
{
    private const int LOT = 200;
    private const int LOT_INSERTION = 500;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PrieresCorrectionService $prieresCorrection,
        private readonly PretriseManquanteService $pretriseManquante,
        private readonly DeclencheursOrphelinsService $declencheursOrphelins,
        private readonly PersonnageService $personnageService,
        private readonly PersonnageRepository $personnageRepository,
    ) {
    }

    /**
     * Calcule les anomalies (de tous les vivants, ou des seuls personnages donnés).
     *
     * @param list<int>|null $ids
     * @return list<Ligne>
     */
    public function calculer(?array $ids = null): array
    {
        $lignes = [...$this->anomaliesSql($ids), ...$this->anomaliesPhp($ids)];
        usort($lignes, static fn (array $a, array $b): int => [$a['personnage'], $a['code']->value] <=> [$b['personnage'], $b['code']->value]);

        return $lignes;
    }

    /**
     * Remplace les anomalies enregistrées (toutes, ou celles des personnages donnés) en une transaction.
     *
     * @param list<Ligne>    $lignes
     * @param list<int>|null $ids
     */
    public function enregistrer(array $lignes, ?array $ids = null): void
    {
        $connexion = $this->connexion();
        $maintenant = (new DateTimeImmutable())->format('Y-m-d H:i:s');

        $connexion->transactional(static function (Connection $connexion) use ($lignes, $ids, $maintenant): void {
            if (null === $ids) {
                $connexion->executeStatement('DELETE FROM personnage_anomalie');
            } elseif ([] !== $ids) {
                $connexion->executeStatement('DELETE FROM personnage_anomalie WHERE personnage_id IN (:ids)', ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]);
            }

            foreach (array_chunk($lignes, self::LOT_INSERTION) as $lot) {
                $valeurs = [];
                $parametres = [];
                foreach ($lot as $ligne) {
                    $valeurs[] = '(?, ?, ?, ?, ?, ?)';
                    array_push($parametres, $ligne['personnage'], $ligne['code']->value, mb_substr($ligne['detail'], start: 0, length: 255), $ligne['attendu'], $ligne['reel'], $maintenant);
                }
                $connexion->executeStatement('INSERT INTO personnage_anomalie (personnage_id, code, detail, attendu, reel, calcule_le) VALUES ' . implode(', ', $valeurs), $parametres);
            }
        });
    }

    /**
     * @param list<int>|null $ids
     * @return list<Ligne>
     */
    private function anomaliesSql(?array $ids): array
    {
        $vivants = 'p.vivant = 1' . (null === $ids ? '' : ' AND p.id IN (:ids)');

        $requetes = [
            AnomalieType::XP_ECART->value => <<<SQL
                SELECT p.id AS personnage, CONCAT('XP ', COALESCE(p.xp, 0), ' au lieu de ', COALESCE(g.total, 0) - COALESCE(u.total, 0)) AS detail,
                       COALESCE(g.total, 0) - COALESCE(u.total, 0) AS attendu, COALESCE(p.xp, 0) AS reel
                FROM personnage p
                LEFT JOIN (SELECT personnage_id, SUM(xp_gain) total FROM experience_gain WHERE deleted_at IS NULL GROUP BY personnage_id) g ON g.personnage_id = p.id
                LEFT JOIN (SELECT personnage_id, SUM(xp_use) total FROM experience_usage WHERE deleted_at IS NULL GROUP BY personnage_id) u ON u.personnage_id = p.id
                WHERE {$vivants} AND COALESCE(p.xp, 0) <> COALESCE(g.total, 0) - COALESCE(u.total, 0)
                SQL,
            AnomalieType::XP_NEGATIVE->value => <<<SQL
                SELECT p.id AS personnage, CONCAT('XP ', p.xp) AS detail, 0 AS attendu, p.xp AS reel
                FROM personnage p WHERE {$vivants} AND p.xp < 0
                SQL,
            AnomalieType::RENOMMEE_ECART->value => <<<SQL
                SELECT p.id AS personnage, CONCAT('Renommée ', COALESCE(p.renomme, 0), ' au lieu de ', COALESCE(h.total, 0)) AS detail,
                       COALESCE(h.total, 0) AS attendu, COALESCE(p.renomme, 0) AS reel
                FROM personnage p
                LEFT JOIN (SELECT personnage_id, SUM(renomme) total FROM renomme_history GROUP BY personnage_id) h ON h.personnage_id = p.id
                WHERE {$vivants} AND COALESCE(p.renomme, 0) <> COALESCE(h.total, 0)
                SQL,
            AnomalieType::LANGUE_EN_DOUBLE->value => <<<SQL
                SELECT p.id AS personnage, CONCAT(GROUP_CONCAT(DISTINCT l.label ORDER BY l.label SEPARATOR ', '), ' en double') AS detail,
                       NULL AS attendu, NULL AS reel
                FROM personnage p
                JOIN (SELECT personnage_id, langue_id FROM personnage_langues GROUP BY personnage_id, langue_id HAVING COUNT(*) > 1) d ON d.personnage_id = p.id
                JOIN langue l ON l.id = d.langue_id
                WHERE {$vivants}
                GROUP BY p.id
                SQL,
            AnomalieType::DOUBLE_INSCRIPTION->value => <<<SQL
                SELECT p.id AS personnage, CONCAT('Inscrit ', d.nombre, ' fois à ', g.label) AS detail, 1 AS attendu, d.nombre AS reel
                FROM personnage p
                JOIN (SELECT personnage_id, gn_id, COUNT(*) nombre FROM participant WHERE personnage_id IS NOT NULL GROUP BY personnage_id, gn_id HAVING COUNT(*) > 1) d ON d.personnage_id = p.id
                JOIN gn g ON g.id = d.gn_id
                WHERE {$vivants}
                SQL,
            AnomalieType::MORT_INSCRIT->value => <<<SQL
                SELECT DISTINCT p.id AS personnage, CONCAT('Mort, inscrit à ', g.label) AS detail, NULL AS attendu, NULL AS reel
                FROM personnage p
                JOIN participant pa ON pa.personnage_id = p.id
                JOIN gn g ON g.id = pa.gn_id AND g.actif = 1
                WHERE p.vivant = 0
                SQL . (null === $ids ? '' : ' AND p.id IN (:ids)'),
            // Les compétences données par le personnage secondaire d'une participation (soldats créés au verrouillage du GN)
            // sautent un niveau.
            AnomalieType::NIVEAU_SAUTE->value => <<<SQL
                SELECT p.id AS personnage, CONCAT(GROUP_CONCAT(DISTINCT CONCAT(f.label, ' ', l.label) ORDER BY f.label SEPARATOR ', '), ' sans le niveau précédent') AS detail,
                       NULL AS attendu, NULL AS reel
                FROM personnage p
                JOIN personnages_competences pc ON pc.personnage_id = p.id
                JOIN competence c ON c.id = pc.competence_id
                JOIN competence_family f ON f.id = c.competence_family_id
                JOIN level l ON l.id = c.level_id AND l.`index` > 1
                WHERE {$vivants}
                  AND NOT EXISTS (
                      SELECT 1 FROM participant ps
                      JOIN personnage_secondaire_competence s ON s.personnage_secondaire_id = ps.personnage_secondaire_id
                      WHERE ps.personnage_id = p.id AND s.competence_id = c.id
                  )
                  AND NOT EXISTS (
                      SELECT 1 FROM personnages_competences pc2
                      JOIN competence c2 ON c2.id = pc2.competence_id
                      JOIN level l2 ON l2.id = c2.level_id
                      WHERE pc2.personnage_id = p.id AND c2.competence_family_id = c.competence_family_id AND l2.`index` = l.`index` - 1
                  )
                GROUP BY p.id
                SQL,
            // Le retrait d'une compétence rembourse par un gain « Suppression de la compétence Famille - Niveau », tronqué
            // à 100 octets (substr) : comparaison sur la longueur réellement enregistrée.
            AnomalieType::XP_SANS_COMPETENCE->value => <<<SQL
                SELECT p.id AS personnage, CONCAT(SUM(u.xp_use), ' XP : ', GROUP_CONCAT(DISTINCT CONCAT(f.label, ' - ', l.label) ORDER BY f.label SEPARATOR ', ')) AS detail,
                       0 AS attendu, SUM(u.xp_use) AS reel
                FROM personnage p
                JOIN experience_usage u ON u.personnage_id = p.id
                JOIN competence c ON c.id = u.competence_id
                JOIN competence_family f ON f.id = c.competence_family_id
                JOIN level l ON l.id = c.level_id
                WHERE {$vivants} AND u.deleted_at IS NULL
                  AND NOT EXISTS (SELECT 1 FROM personnages_competences pc WHERE pc.personnage_id = p.id AND pc.competence_id = u.competence_id)
                  AND NOT EXISTS (
                      SELECT 1 FROM experience_gain g
                      WHERE g.personnage_id = p.id AND g.deleted_at IS NULL
                        AND g.explanation LIKE 'Suppression de la compétence %'
                        AND g.explanation = LEFT(CONCAT('Suppression de la compétence ', f.label, ' - ', l.label), CHAR_LENGTH(g.explanation))
                  )
                GROUP BY p.id
                SQL,
            AnomalieType::APPRENTISSAGE_INUTILE->value => <<<SQL
                SELECT p.id AS personnage, CONCAT(GROUP_CONCAT(DISTINCT CONCAT(f.label, ' - ', l.label) ORDER BY f.label SEPARATOR ', '), ' déjà acquis') AS detail,
                       NULL AS attendu, NULL AS reel
                FROM personnage p
                JOIN personnage_apprentissage a ON a.personnage_id = p.id AND a.date_usage IS NULL AND a.deleted_at IS NULL
                JOIN personnages_competences pc ON pc.personnage_id = p.id AND pc.competence_id = a.competence_id
                JOIN competence c ON c.id = a.competence_id
                JOIN competence_family f ON f.id = c.competence_family_id
                JOIN level l ON l.id = c.level_id
                WHERE {$vivants}
                GROUP BY p.id
                SQL,
            // Les PNJ (billet dont le libellé contient PNJ) n'ont pas de groupe.
            AnomalieType::SANS_GROUPE->value => <<<SQL
                SELECT p.id AS personnage, CONCAT('Sans groupe à ', MIN(g.label)) AS detail, NULL AS attendu, NULL AS reel
                FROM personnage p
                JOIN participant pa ON pa.personnage_id = p.id AND pa.groupe_gn_id IS NULL
                JOIN gn g ON g.id = pa.gn_id AND g.actif = 1
                LEFT JOIN billet b ON b.id = pa.billet_id
                WHERE {$vivants} AND (b.id IS NULL OR LOCATE('PNJ', UPPER(b.label)) = 0)
                GROUP BY p.id
                SQL,
            AnomalieType::SANS_COMPTE->value => <<<SQL
                SELECT p.id AS personnage, 'Aucun compte joueur' AS detail, NULL AS attendu, NULL AS reel
                FROM personnage p WHERE {$vivants} AND p.user_id IS NULL
                SQL,
            // Tranche d'un mortel : la plus haute dont l'âge minimum est atteint ; une tranche immortelle n'est pas vérifiée.
            AnomalieType::TRANCHE_AGE->value => <<<SQL
                SELECT p.id AS personnage, CONCAT(p.age_reel, ' ans : ', a.label, ' au lieu de ', t.label) AS detail, NULL AS attendu, p.age_reel AS reel
                FROM personnage p
                JOIN age a ON a.id = p.age_id AND a.immortel = 0
                JOIN age t ON t.id = (
                    SELECT a2.id FROM age a2 WHERE a2.immortel = 0 AND a2.minimumValue <= p.age_reel ORDER BY a2.minimumValue DESC LIMIT 1
                )
                WHERE {$vivants} AND p.age_reel IS NOT NULL AND t.id <> p.age_id
                SQL,
            // La décision (bonus acquis ou non) est figée à la première participation dans un groupe.
            AnomalieType::BONUS_ORIGINE_MANQUANT->value => <<<SQL
                SELECT p.id AS personnage, CONCAT(COUNT(DISTINCT ob.bonus_id), ' bonus d''origine sans décision') AS detail,
                       NULL AS attendu, COUNT(DISTINCT ob.bonus_id) AS reel
                FROM personnage p
                JOIN origine_bonus ob ON ob.territoire_id = p.territoire_id AND ob.status = 'ACTIVE'
                JOIN bonus b ON b.id = ob.bonus_id AND b.periode = 'NATIVE'
                WHERE {$vivants}
                  AND EXISTS (SELECT 1 FROM participant pa WHERE pa.personnage_id = p.id AND pa.groupe_gn_id IS NOT NULL)
                  AND NOT EXISTS (SELECT 1 FROM personnage_bonus pb WHERE pb.personnage_id = p.id AND pb.source = 'ORIGINE')
                GROUP BY p.id
                SQL,
        ];

        $lignes = [];
        foreach ($requetes as $code => $sql) {
            /** @var list<array{personnage: int|string, detail: string, attendu: int|string|null, reel: int|string|null}> $resultats */
            $resultats = $this->connexion()->fetchAllAssociative($sql, ...$this->parametresIds($ids));
            foreach ($resultats as $resultat) {
                $lignes[] = [
                    'personnage' => (int) $resultat['personnage'],
                    'code' => AnomalieType::from($code),
                    'detail' => $resultat['detail'],
                    'attendu' => null === $resultat['attendu'] ? null : (int) $resultat['attendu'],
                    'reel' => null === $resultat['reel'] ? null : (int) $resultat['reel'],
                ];
            }
        }

        return $lignes;
    }

    /**
     * Langues, potions, sorts et prières : calcul PHP par lots de personnages vivants.
     *
     * @param list<int>|null $ids
     * @return list<Ligne>
     */
    private function anomaliesPhp(?array $ids): array
    {
        $lignes = [];
        foreach (array_chunk($this->vivants($ids), self::LOT) as $lot) {
            foreach ($this->personnageRepository->findBy(['id' => $lot]) as $personnage) {
                array_push($lignes, ...$this->anomaliesDuPersonnage($personnage));
            }
            $this->entityManager->clear();
            $this->pretriseManquante->reinitialiser();
        }

        return $lignes;
    }

    /** @return list<Ligne> */
    private function anomaliesDuPersonnage(Personnage $personnage): array
    {
        $lignes = [];
        $messages = [
            AnomalieType::LANGUES->value => $this->personnageService->languesAnomaliesMessage($personnage),
            AnomalieType::POTIONS->value => $personnage->getPotionAnomalieMessage(),
            AnomalieType::SORTS->value => $personnage->getSortAnomalieMessage(),
        ];
        foreach ($messages as $code => $message) {
            if ('' !== trim($message)) {
                $lignes[] = $this->ligne($personnage, AnomalieType::from($code), trim($message));
            }
        }

        $orphelins = $this->declencheursOrphelins->orphelins($personnage);
        if ([] !== $orphelins) {
            $detail = implode(', ', array_map(static fn (string $tag, int $nombre): string => $tag . ' x' . $nombre, array_keys($orphelins), $orphelins));
            $lignes[] = $this->ligne($personnage, AnomalieType::DECLENCHEUR_ORPHELIN, $detail, 0, array_sum($orphelins));
        }

        return [...$lignes, ...$this->anomaliesPrieres($personnage)];
    }

    /**
     * Prières, par ordre de priorité : Prêtrise manquante (04a), puis religion Fervent/Fanatique à choisir (04b), puis
     * écarts au quota de la commande app:prieres:corriger (04c, 04d, 04e).
     *
     * @return list<Ligne>
     */
    private function anomaliesPrieres(Personnage $personnage): array
    {
        $pretrise = $this->pretriseManquante->analyser($personnage);
        if ('aucun' !== $pretrise['statut']) {
            $detail = 'Prêtrise ' . implode(', ', $pretrise['niveaux']) . ' manquante' . ('' === $pretrise['motif'] ? '' : ' (' . $pretrise['motif'] . ')');

            return [$this->ligne($personnage, AnomalieType::PRIERES_SANS_PRETRISE, $detail)];
        }

        if ($personnage->isPretreSansReligionFervente()) {
            return [$this->ligne($personnage, AnomalieType::PRETRE_SANS_RELIGION, 'Aucune religion Fervent ou Fanatique : aucune prière attribuable')];
        }

        $parCode = [];
        foreach ($this->prieresCorrection->analyser($personnage) as $action) {
            $code = match ($action['motif']) {
                PrieresCorrectionService::MOTIF_ORPHELINE => AnomalieType::PRIERES_SANS_PRETRISE,
                PrieresCorrectionService::MOTIF_HORS_RELIGION => AnomalieType::PRIERE_HORS_RELIGION,
                PrieresCorrectionService::MOTIF_MANQUANTE => AnomalieType::PRIERE_MANQUANTE,
                default => AnomalieType::PRIERES_EN_TROP,
            };
            $parCode[$code->value][] = $action;
        }

        $lignes = [];
        foreach ($parCode as $code => $actions) {
            $niveaux = array_values(array_unique(array_map(static fn (array $action): int => $action['niveau'], $actions)));
            $lignes[] = $this->ligne($personnage, AnomalieType::from($code), \count($actions) . ' prière(s), niveau ' . implode(', ', $niveaux), null, \count($actions));
        }

        return $lignes;
    }

    /** @return Ligne */
    private function ligne(Personnage $personnage, AnomalieType $code, string $detail, ?int $attendu = null, ?int $reel = null): array
    {
        return ['personnage' => (int) $personnage->getId(), 'code' => $code, 'detail' => $detail, 'attendu' => $attendu, 'reel' => $reel];
    }

    /**
     * @param list<int>|null $ids
     * @return list<int>
     */
    private function vivants(?array $ids): array
    {
        $sql = 'SELECT id FROM personnage WHERE vivant = 1' . (null === $ids ? '' : ' AND id IN (:ids)') . ' ORDER BY id';

        return array_map(intval(...), $this->connexion()->fetchFirstColumn($sql, ...$this->parametresIds($ids)));
    }

    /**
     * Paramètres de la liste d'ids, seulement quand la requête en a une.
     *
     * @param list<int>|null $ids
     * @return array{0: array<string, list<int>>, 1: array<string, ArrayParameterType>}
     */
    private function parametresIds(?array $ids): array
    {
        return null === $ids ? [[], []] : [['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]];
    }

    private function connexion(): Connection
    {
        return $this->entityManager->getConnection();
    }
}
