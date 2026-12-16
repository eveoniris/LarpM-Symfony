<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Dernière manifestation d'une personne, point de départ de la purge des comptes inactifs.
 *
 * Écrit en SQL direct : appelé pendant la connexion, il ne doit ni dépendre de l'état de l'ORM ni
 * déclencher ses écouteurs. Une manifestation annule l'alerte d'inactivité déjà envoyée.
 */
final readonly class ManifestationService
{
    /** Valeur plancher de GREATEST(), qui renvoie NULL dès qu'un argument est NULL. */
    private const string PLANCHER = '1000-01-01 00:00:00';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param bool $connexion vrai pour une connexion réussie : renseigne aussi lastConnectionDate
     */
    public function enregistrer(int $userId, ?DateTimeImmutable $now = null, bool $connexion = false): void
    {
        $sql = 'UPDATE user SET derniere_manifestation_at = :now, alerte_inactivite_at = NULL' . ($connexion ? ', lastConnectionDate = :now' : '') . ' WHERE id = :user';

        $this->connection->executeStatement($sql, [
            'now' => ($now ?? new DateTimeImmutable())->format('Y-m-d H:i:s'),
            'user' => $userId,
        ]);
    }

    /**
     * Initialisation des comptes sans date de manifestation : la plus récente des traces passées
     * (création, dernière connexion, connexion réussie hors prise de contrôle, inscription et fin de GN,
     * billet attribué, message écrit, clé d'API utilisée, demande de données). Un compte sans aucune trace
     * reste à NULL : il est traité comme ancien (alerte d'abord).
     *
     * La migration Version20261216100000 joue la même requête.
     *
     * @return int nombre de comptes initialisés
     */
    public function initialiser(?DateTimeImmutable $now = null): int
    {
        return (int) $this->connection->executeStatement(self::sqlInitialisation(), [
            'now' => ($now ?? new DateTimeImmutable())->format('Y-m-d H:i:s'),
            'plancher' => self::PLANCHER,
        ]);
    }

    public static function sqlInitialisation(): string
    {
        $sources = [
            'u.creation_date',
            'u.lastConnectionDate',
            "(SELECT MAX(lh.date) FROM login_history lh WHERE lh.user_id = u.id AND lh.success = 1 AND lh.method <> 'switch_user')",
            '(SELECT MAX(p.subscription_date) FROM participant p WHERE p.user_id = u.id AND p.subscription_date <= :now)',
            '(SELECT MAX(g.date_fin) FROM participant p JOIN gn g ON g.id = p.gn_id WHERE p.user_id = u.id AND g.date_fin <= :now)',
            '(SELECT MAX(p.billet_date) FROM participant p WHERE p.user_id = u.id AND p.billet_date <= :now)',
            '(SELECT MAX(m.creation_date) FROM message m WHERE m.auteur = u.id AND m.creation_date <= :now)',
            '(SELECT MAX(a.last_used_at) FROM api_client a WHERE a.user_id = u.id)',
            "(SELECT MAX(d.demandee_le) FROM demande_donnees d WHERE d.user_id = u.id AND d.type <> 'inactivite')",
        ];

        $plus = implode(', ', array_map(static fn (string $source): string => sprintf('COALESCE(%s, :plancher)', $source), $sources));

        return sprintf('UPDATE user u SET u.derniere_manifestation_at = NULLIF(GREATEST(%s), :plancher) WHERE u.derniere_manifestation_at IS NULL', $plus);
    }
}
