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
                LEFT JOIN (SELECT personnage_id, SUM(xp_use) total FROM experience_usage GROUP BY personnage_id) u ON u.personnage_id = p.id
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
            AnomalieType::LANGUES->value => $personnage->getLanguesAnomaliesMessage(),
            AnomalieType::POTIONS->value => $personnage->getPotionAnomalieMessage(),
            AnomalieType::SORTS->value => $personnage->getSortAnomalieMessage(),
        ];
        foreach ($messages as $code => $message) {
            if ('' !== trim($message)) {
                $lignes[] = $this->ligne($personnage, AnomalieType::from($code), trim($message));
            }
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
