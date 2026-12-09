<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Restriction;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Reprise des restrictions alimentaires vers la liste fermée de RestrictionsReferentiel.
 *
 * analyser() ne modifie rien ; appliquer() écrit tout dans une transaction.
 *
 * @phpstan-type Analyse array{
 *     inconnues: list<array{0: int, 1: string}>,
 *     parCode: array<string, int>,
 *     manquantes: list<string>,
 *     anciennes: list<int>,
 *     apres: array<int, array<string, true>>,
 *     aucuneRetiree: int,
 *     nbLiensAvant: int,
 * }
 */
final readonly class RestrictionsReprise
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return Analyse
     */
    public function analyser(): array
    {
        /** @var array<int, array{label: string, code: ?string}> $existantes */
        $existantes = $this->connection->fetchAllAssociativeIndexed('SELECT id, label, code FROM restriction ORDER BY id');

        $inconnues = [];
        $parCode = [];
        $anciennes = [];
        foreach ($existantes as $id => $ligne) {
            if (self::estRetenue($ligne['code'])) {
                $parCode[(string) $ligne['code']] = (int) $id;

                continue;
            }

            $anciennes[] = (int) $id;
            if (!\array_key_exists((int) $id, RestrictionsReferentiel::CORRESPONDANCE)) {
                $inconnues[] = [(int) $id, $ligne['label']];
            }
        }

        $analyse = [
            'inconnues' => $inconnues,
            'parCode' => $parCode,
            'manquantes' => array_values(array_diff(array_keys(RestrictionsReferentiel::LISTE), array_keys($parCode))),
            'anciennes' => $anciennes,
            'apres' => [],
            'aucuneRetiree' => 0,
            'nbLiensAvant' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM user_has_restriction'),
        ];

        if ([] === $inconnues) {
            [$analyse['apres'], $analyse['aucuneRetiree']] = $this->choixApres($existantes);
        }

        return $analyse;
    }

    /**
     * @param Analyse $analyse
     *
     * @return int nombre de confirmations remises à vide
     */
    public function appliquer(array $analyse, int $auteur): int
    {
        return $this->connection->transactional(function () use ($analyse, $auteur): int {
            $this->ecrireListe($auteur);

            $this->connection->executeStatement('DELETE FROM user_has_restriction');
            foreach ($analyse['apres'] as $userId => $codes) {
                $this->connection->executeStatement(
                    'INSERT INTO user_has_restriction (user_id, restriction_id) SELECT :user, id FROM restriction WHERE code IN (:codes)',
                    ['user' => $userId, 'codes' => array_keys($codes)],
                    ['codes' => ArrayParameterType::STRING],
                );
            }

            $this->connection->executeStatement(
                'DELETE FROM restriction WHERE id IN (:ids)',
                // L'id 0 n'existe pas : il évite une liste IN () vide.
                ['ids' => [0, ...$analyse['anciennes']]],
                ['ids' => ArrayParameterType::INTEGER],
            );

            return (int) $this->connection->executeStatement('UPDATE user SET restrictions_saisies_le = NULL WHERE restrictions_saisies_le IS NOT NULL');
        });
    }

    private static function estRetenue(?string $code): bool
    {
        return null !== $code && \array_key_exists($code, RestrictionsReferentiel::LISTE);
    }

    /**
     * Nouveaux choix de chaque utilisateur, en codes de la liste retenue ; « Aucune » est retirée si d'autres valeurs restent.
     *
     * @param array<int, array{label: string, code: ?string}> $existantes
     *
     * @return array{0: array<int, array<string, true>>, 1: int}
     */
    private function choixApres(array $existantes): array
    {
        $apres = [];
        foreach ($this->connection->fetchAllAssociative('SELECT user_id, restriction_id FROM user_has_restriction') as $lien) {
            $userId = (int) $lien['user_id'];
            $restrictionId = (int) $lien['restriction_id'];
            $code = $existantes[$restrictionId]['code'];
            $cibles = self::estRetenue($code) ? [(string) $code] : RestrictionsReferentiel::CORRESPONDANCE[$restrictionId];

            $apres[$userId] = ($apres[$userId] ?? []) + array_fill_keys($cibles, value: true);
        }

        $aucuneRetiree = 0;
        foreach ($apres as $userId => $codes) {
            if (\count($codes) < 2 || !\array_key_exists(Restriction::CODE_AUCUNE, $codes)) {
                continue;
            }

            unset($apres[$userId][Restriction::CODE_AUCUNE]);
            ++$aucuneRetiree;
        }

        return [$apres, $aucuneRetiree];
    }

    /**
     * Crée les valeurs manquantes et aligne libellé, catégorie et ordre de celles déjà présentes (clé unique sur le code).
     */
    private function ecrireListe(int $auteur): void
    {
        $ordre = 0;
        $maintenant = date('Y-m-d H:i:s');
        foreach (RestrictionsReferentiel::LISTE as $code => [$categorie, $label]) {
            $ordre += 10;
            $this->connection->executeStatement("INSERT INTO restriction (code, label, categorie, ordre, actif, discr, auteur_id, creation_date, update_date)
                 VALUES (:code, :label, :categorie, :ordre, 1, 'extended', :auteur, :maintenant, :maintenant)
                 ON DUPLICATE KEY UPDATE label = :label, categorie = :categorie, ordre = :ordre, actif = 1, update_date = :maintenant", [
                'code' => $code,
                'label' => $label,
                'categorie' => $categorie,
                'ordre' => $ordre,
                'auteur' => $auteur,
                'maintenant' => $maintenant,
            ]);
        }
    }
}
