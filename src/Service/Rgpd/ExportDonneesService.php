<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use RuntimeException;
use ZipArchive;

/**
 * Export des données personnelles d'un compte (droit d'accès et portabilité, RGPD art. 15 et 20).
 *
 * Choix techniques :
 * - SQL direct (DBAL) sur les vraies tables, en lecture seule, uniquement les lignes du compte.
 * - Jamais de mot de passe, jeton, sel ni secret d'API : ces colonnes ne sont pas sélectionnées.
 * - Les dates sont renvoyées en chaînes, les colonnes JSON sont décodées.
 * - Le zip contient donnees.json (tout), un CSV par section non vide et LISEZMOI.txt.
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
class ExportDonneesService
{
    public const int LIMITE_JOURNAL = 5000;

    /** Colonnes dont le contenu est du JSON à décoder. */
    private const array COLONNES_JSON = ['roles', 'raw_data', 'data', 'perimetre', 'rapport'];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function collecter(int $userId): array
    {
        $p = ['user' => $userId];

        $sections = [
            'compte' => $this->lignes(
                'SELECT id, email, username, email_contact, discord_pseudo, discord_id, ui_theme, notification_email, trombineUrl, creation_date, lastConnectionDate, roles, restrictions_saisies_le FROM user WHERE id = :user',
                $p,
            ),
            'etat_civil' => $this->lignes('SELECT e.* FROM etat_civil e JOIN user u ON u.etat_civil_id = e.id WHERE u.id = :user', $p),
            'restrictions' => $this->lignes(
                'SELECT r.label, r.code, r.categorie FROM user_has_restriction uhr JOIN restriction r ON r.id = uhr.restriction_id WHERE uhr.user_id = :user ORDER BY r.ordre, r.id',
                $p,
            ),
            'participations' => $this->lignes(
                'SELECT p.id, g.label AS gn, g.date_debut AS gn_date_debut, g.date_fin AS gn_date_fin, p.subscription_date, p.billet_date, p.valide_ci_le,'
                . ' p.couchage, p.special, b.label AS billet, gr.nom AS groupe, p.personnage_id'
                . ' FROM participant p JOIN gn g ON g.id = p.gn_id LEFT JOIN billet b ON b.id = p.billet_id'
                . ' LEFT JOIN groupe_gn gg ON gg.id = p.groupe_gn_id LEFT JOIN groupe gr ON gr.id = gg.groupe_id'
                . ' WHERE p.user_id = :user ORDER BY p.id',
                $p,
            ),
            'personnages' => $this->lignes(
                'SELECT id, nom, surnom, photo, materiel, trombineUrl, age_reel, vivant, xp, renomme, heroisme, richesse, intrigue FROM personnage WHERE user_id = :user ORDER BY id',
                $p,
            ),
            'personnages_backgrounds' => $this->lignes(
                'SELECT pb.id, pb.personnage_id, pb.text, pb.visibility, pb.creation_date, pb.update_date'
                . ' FROM personnage_background pb JOIN personnage pe ON pe.id = pb.personnage_id WHERE pe.user_id = :user ORDER BY pb.id',
                $p,
            ),
            'billets' => $this->lignes('SELECT id, label, description, gn_id, helloasso_product_id, creation_date, update_date FROM billet WHERE createur_id = :user ORDER BY id', $p),
            'billets_sync' => $this->lignes(
                'SELECT id, order_id, product_id, email, nom, status, price, synchronise_le, valide_le, gn_id, billet_id, raw_data FROM billet_sync WHERE user_id = :user ORDER BY id',
                $p,
            ),
            'messages_recus' => $this->lignes('SELECT id, title, text, creation_date, update_date, lu, archived FROM message WHERE destinataire = :user ORDER BY id', $p),
            'messages_envoyes' => $this->lignes('SELECT id, title, text, creation_date, update_date, lu, archived FROM message WHERE auteur = :user ORDER BY id', $p),
            'notifications' => $this->lignes('SELECT id, text, date, url FROM notification WHERE user_id = :user ORDER BY id', $p),
            'historique_connexions' => $this->lignes('SELECT id, identifier, date, method, success, failure_reason, ip, user_agent FROM login_history WHERE user_id = :user ORDER BY id', $p),
            'journal_actions' => $this->lignes(sprintf('SELECT id, type, date, data, ip, user_agent FROM log_action WHERE user_id = :user ORDER BY id DESC LIMIT %d', self::LIMITE_JOURNAL), $p),
            'clients_api' => $this->lignes('SELECT id, name, client_id, active, created_at, last_used_at, gn_id FROM api_client WHERE user_id = :user ORDER BY id', $p),
            'emprunts_materiel' => $this->lignes(
                'SELECT numero_demande AS numero, statut, date_demande, nom_emprunteur, telephone, email, adresse, piece_identite, raison_emprunt, lieu_utilisation, commentaire'
                . ' FROM stock_panier WHERE emprunteur_id = :user AND nom_emprunteur IS NOT NULL AND emprunt_id IS NULL'
                . ' UNION ALL SELECT numero_dossier, statut_dossier, date_emprunt, nom_emprunteur, telephone, email, adresse, piece_identite, raison_emprunt, lieu_utilisation, commentaire'
                . ' FROM stock_emprunt WHERE emprunteur_id = :user ORDER BY date_demande, numero',
                $p,
            ),
            'documents' => $this->lignes('SELECT id, code, titre, documentUrl, creation_date, update_date FROM document WHERE user_id = :user ORDER BY id', $p),
            'debriefings' => $this->lignes('SELECT id, titre, creation_date, update_date, groupe_id, gn_id FROM debriefing WHERE user_id = :user ORDER BY id', $p),
            'relectures' => $this->lignes('SELECT id, date, statut, intrigue_id FROM relecture WHERE user_id = :user ORDER BY id', $p),
            'rumeurs' => $this->lignes('SELECT id, creation_date, update_date, gn_id, territoire_id FROM rumeur WHERE user_id = :user ORDER BY id', $p),
            'intrigues' => $this->lignes('SELECT id, titre, date_creation, date_update, state FROM intrigue WHERE user_id = :user ORDER BY id', $p),
        ];

        // Table créée par une migration récente : absente d'une base non à jour, la section reste alors vide.
        $sections['demandes_donnees'] = $this->connection->createSchemaManager()->tablesExist(['demande_donnees'])
            ? $this->lignes('SELECT id, type, statut, perimetre, demandee_le, confirmee_le, echeance_le, executee_le, motif_refus, rapport FROM demande_donnees WHERE user_id = :user ORDER BY id', $p)
            : [];

        return $sections;
    }

    /**
     * @return array{fichiers: int, sections: array<string, int>, taille: int}
     */
    public function genererZip(int $userId, string $cheminZip, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $sections = $this->collecter($userId);

        $dossier = dirname($cheminZip);
        if (!is_dir($dossier) && !mkdir($dossier, permissions: 0o775, recursive: true) && !is_dir($dossier)) {
            throw new RuntimeException(sprintf('Impossible de créer le dossier "%s".', $dossier));
        }
        if (is_file($cheminZip)) {
            unlink($cheminZip);
        }

        $zip = new ZipArchive();
        if (true !== $zip->open($cheminZip, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
            throw new RuntimeException(sprintf('Impossible de créer le zip "%s".', $cheminZip));
        }

        $comptes = [];
        $fichiers = 0;
        $zip->addFromString('donnees.json', (string) json_encode($sections, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        ++$fichiers;

        foreach ($sections as $nom => $lignes) {
            $comptes[$nom] = count($lignes);
            if ([] === $lignes) {
                continue;
            }
            $zip->addFromString($nom . '.csv', $this->csv($lignes));
            ++$fichiers;
        }

        $zip->addFromString('LISEZMOI.txt', $this->lisezMoi($comptes, $now));
        ++$fichiers;

        $zip->close();

        return ['fichiers' => $fichiers, 'sections' => $comptes, 'taille' => (int) filesize($cheminZip)];
    }

    /**
     * @param array<string, scalar|null> $params
     *
     * @return list<array<string, mixed>>
     */
    private function lignes(string $sql, array $params): array
    {
        $rows = [];
        foreach ($this->connection->fetchAllAssociative($sql, $params) as $row) {
            foreach ($row as $colonne => $valeur) {
                if (!in_array($colonne, self::COLONNES_JSON, strict: true) || !is_string($valeur) || '' === $valeur) {
                    continue;
                }
                $row[$colonne] = $this->decoderJson($valeur);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function decoderJson(string $valeur): mixed
    {
        $decode = json_decode($valeur, true);

        return JSON_ERROR_NONE === json_last_error() ? $decode : $valeur;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private function csv(array $lignes): string
    {
        $colonnes = [];
        foreach ($lignes as $ligne) {
            foreach (array_keys($ligne) as $cle) {
                $colonnes[(string) $cle] = true;
            }
        }
        $colonnes = array_keys($colonnes);

        $flux = fopen('php://temp', mode: 'r+');
        if (false === $flux) {
            throw new \RuntimeException('Impossible d\'ouvrir le flux CSV.');
        }
        fwrite($flux, "\xEF\xBB\xBF");
        fputcsv($flux, $colonnes, ';', '"', '\\', "\n");
        foreach ($lignes as $ligne) {
            $valeurs = [];
            foreach ($colonnes as $colonne) {
                $valeur = $ligne[$colonne] ?? null;
                $valeurs[] = is_array($valeur) ? json_encode($valeur, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $valeur;
            }
            fputcsv($flux, $valeurs, ';', '"', '\\', "\n");
        }
        rewind($flux);

        return (string) stream_get_contents($flux);
    }

    /**
     * @param array<string, int> $comptes
     */
    private function lisezMoi(array $comptes, DateTimeImmutable $now): string
    {
        $detail = '';
        foreach ($comptes as $nom => $nombre) {
            $detail .= sprintf("  - %s : %d ligne(s)\n", $nom, $nombre);
        }

        return (
            "Export de vos données personnelles (LarpManager)\n"
            . "================================================\n\n"
            . sprintf("Généré le %s.\n\n", $now->format('d/m/Y à H:i'))
            . "Contenu de cette archive :\n"
            . "  - donnees.json : l'ensemble de vos données, dans un format structuré réutilisable (portabilité).\n"
            . "  - un fichier CSV par type de données non vide (séparateur point-virgule, encodage UTF-8, lisible dans Excel).\n"
            . "  - ce fichier LISEZMOI.txt.\n\n"
            . "Nombre de lignes par type de données :\n"
            . $detail
            . "\n"
            . "Ce que cet export ne contient pas :\n"
            . "  - votre mot de passe et les jetons de sécurité, qui ne sont jamais exportés ;\n"
            . "  - les données des autres joueurs et les textes réservés à l'organisation.\n\n"
            . "Conservation : les journaux de sécurité (connexions, actions) et les données comptables (billetterie, justificatifs de paiement)\n"
            . "peuvent être conservés selon les durées légales, même après une demande d'effacement.\n\n"
            . "Une question, une rectification, une demande d'effacement : gestion@eveoniris.com\n"
        );
    }
}
