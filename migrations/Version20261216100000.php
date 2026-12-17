<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Purge des comptes inactifs : date de dernière manifestation de la personne et date du mail d'alerte.
 *
 * La dernière manifestation est initialisée avec la plus récente des traces passées (même requête que
 * App\Service\Rgpd\ManifestationService::initialiser, recopiée ici pour figer la migration). Un compte
 * sans aucune trace reste à NULL : la purge le traite comme ancien, en commençant par l'alerte.
 */
final class Version20261216100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'user : derniere_manifestation_at (initialisée) et alerte_inactivite_at pour la purge des comptes inactifs';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD derniere_manifestation_at DATETIME DEFAULT NULL, ADD alerte_inactivite_at DATETIME DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE user u SET u.derniere_manifestation_at = NULLIF(GREATEST(
                COALESCE(u.creation_date, '1000-01-01 00:00:00'),
                COALESCE(u.lastConnectionDate, '1000-01-01 00:00:00'),
                COALESCE((SELECT MAX(lh.date) FROM login_history lh WHERE lh.user_id = u.id AND lh.success = 1 AND lh.method <> 'switch_user'), '1000-01-01 00:00:00'),
                COALESCE((SELECT MAX(p.subscription_date) FROM participant p WHERE p.user_id = u.id AND p.subscription_date <= NOW()), '1000-01-01 00:00:00'),
                COALESCE((SELECT MAX(g.date_fin) FROM participant p JOIN gn g ON g.id = p.gn_id WHERE p.user_id = u.id AND g.date_fin <= NOW()), '1000-01-01 00:00:00'),
                COALESCE((SELECT MAX(p.billet_date) FROM participant p WHERE p.user_id = u.id AND p.billet_date <= NOW()), '1000-01-01 00:00:00'),
                COALESCE((SELECT MAX(m.creation_date) FROM message m WHERE m.auteur = u.id AND m.creation_date <= NOW()), '1000-01-01 00:00:00'),
                COALESCE((SELECT MAX(a.last_used_at) FROM api_client a WHERE a.user_id = u.id), '1000-01-01 00:00:00'),
                COALESCE((SELECT MAX(d.demandee_le) FROM demande_donnees d WHERE d.user_id = u.id AND d.type <> 'inactivite'), '1000-01-01 00:00:00')
            ), '1000-01-01 00:00:00')
            WHERE u.derniere_manifestation_at IS NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP derniere_manifestation_at, DROP alerte_inactivite_at');
    }
}
