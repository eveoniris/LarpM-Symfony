<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Effacement des données personnelles des emprunts de matériel (gestion du stock). Les dossiers restent, sans les personnes :
 * numéro, objets, dates, caution et statut servent au suivi du stock.
 *
 * - Emprunteur ayant un compte : 12 mois après sa dernière manifestation (fin de la relation, voir ManifestationService).
 *   La demande de suppression d'un compte est une manifestation : l'effacement a donc lieu 12 mois après.
 * - Emprunteur sans compte : 12 mois après la clôture du dossier, litige compris.
 * - Dans les deux cas, jamais avant 12 mois après la clôture : un dossier ouvert ou en litige garde les coordonnées.
 * - Pièce d'identité : 1 mois après la clôture.
 * - Noms libres de responsables (personnes sans compte) : 12 mois après la clôture, ou après la dernière modification de
 *   l'objet pour un responsable d'achat.
 */
final readonly class EmpruntsStockService
{
    public const string ANONYME = 'Anonymisé';
    public const int MOIS = 12;
    public const int MOIS_PIECE_IDENTITE = 1;

    /** Une demande non acceptée n'a pas de dossier : sa date de traitement (ou d'envoi) remplace la clôture. */
    private const string FIN_DEMANDE = 'IF(p.emprunt_id IS NULL, COALESCE(p.date_traitement, p.date_demande), e.date_cloture)';
    private const string DEMANDES = 'stock_panier p LEFT JOIN stock_emprunt e ON e.id = p.emprunt_id LEFT JOIN user u ON u.id = p.emprunteur_id';
    private const string MANIFESTATION = "COALESCE(u.derniere_manifestation_at, '1000-01-01')";
    private const string COORDONNEES = "nom_emprunteur = :anonyme, telephone = '—', adresse = NULL, email = NULL, piece_identite = NULL, commentaire = NULL";

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * En simulation, tout est annulé à la fin : les nombres restent exacts.
     *
     * @return array<string, int> nombre de lignes par nature
     */
    public function purger(DateTimeImmutable $now, bool $appliquer): array
    {
        $limite = ['limite' => $now->modify('-' . self::MOIS . ' months')->format('Y-m-d H:i:s')];
        $limitePiece = ['limite' => $now->modify('-' . self::MOIS_PIECE_IDENTITE . ' month')->format('Y-m-d H:i:s')];
        $anonyme = $limite + ['anonyme' => self::ANONYME];
        $nommes = fn (string $alias): string => preg_replace('/(^|, )/', '$1' . $alias . '.', self::COORDONNEES) ?? '';

        $this->connection->beginTransaction();

        try {
            // Les demandes avant les dossiers : leur délai se lit sur le dossier. Le demandeur n'est retiré que s'il est l'emprunteur.
            $demandesEchues = 'p.nom_emprunteur <> :anonyme AND GREATEST(' . self::FIN_DEMANDE . ', ' . self::MANIFESTATION . ') < :limite';
            $this->executer('UPDATE ' . self::DEMANDES . ' SET p.utilisateur_id = NULL WHERE p.utilisateur_id = p.emprunteur_id AND ' . $demandesEchues, $anonyme);
            $bilan = [
                'demandes' => $this->executer('UPDATE ' . self::DEMANDES . ' SET ' . $nommes('p') . ', p.emprunteur_id = NULL WHERE ' . $demandesEchues, $anonyme),
                'dossiers' => $this->executer(
                    'UPDATE stock_emprunt e LEFT JOIN user u ON u.id = e.emprunteur_id SET '
                    . $nommes('e')
                    . ', e.emprunteur_id = NULL'
                    . ' WHERE e.nom_emprunteur <> :anonyme AND GREATEST(e.date_cloture, '
                    . self::MANIFESTATION
                    . ') < :limite',
                    $anonyme,
                ),
                'pieces_identite' =>
                    $this->executer(
                        'UPDATE ' . self::DEMANDES . " SET p.piece_identite = NULL WHERE p.piece_identite IS NOT NULL AND p.statut <> 'Demandé' AND " . self::FIN_DEMANDE . ' < :limite',
                        $limitePiece,
                    ) + $this->executer('UPDATE stock_emprunt SET piece_identite = NULL WHERE piece_identite IS NOT NULL AND date_cloture < :limite', $limitePiece),
                'responsables' =>
                    $this->executer('UPDATE stock_emprunt SET responsable_sortie_nom = :anonyme WHERE responsable_sortie_nom <> :anonyme AND date_cloture < :limite', $anonyme)
                        + $this->executer(
                            'UPDATE stock_retour r JOIN stock_emprunt e ON e.id = r.emprunt_id SET r.responsable_nom = :anonyme WHERE r.responsable_nom <> :anonyme AND e.date_cloture < :limite',
                            $anonyme,
                        )
                        + $this->executer(
                            'UPDATE stock_objet o LEFT JOIN (SELECT objet_id, MAX(date) AS derniere FROM stock_historique GROUP BY objet_id) h ON h.objet_id = o.id'
                            . ' SET o.responsable_achat_nom = NULL WHERE o.responsable_achat_nom IS NOT NULL AND COALESCE(h.derniere, o.creation_date) < :limite',
                            $limite,
                        ),
            ];

            $appliquer ? $this->connection->commit() : $this->connection->rollBack();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        }

        return $bilan;
    }

    /**
     * @param array<string, string> $parametres
     */
    private function executer(string $sql, array $parametres): int
    {
        return (int) $this->connection->executeStatement($sql, $parametres);
    }
}
