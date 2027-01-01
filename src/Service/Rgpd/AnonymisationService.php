<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use App\Enum\DonneesBloc;
use App\Enum\PersonnageChoix;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Effacement / anonymisation des données personnelles d'un compte, bloc par bloc.
 *
 * Choix techniques :
 * - SQL direct (DBAL) : l'ORM refuse les valeurs nulles de certains setters (nom, téléphone...) et
 *   les clés étrangères RESTRICT interdisent de supprimer le User, qui est donc anonymisé et conservé.
 * - Idempotent : rejouer le service sur le même compte ne change rien de plus.
 * - Transaction unique : en simulation tout est annulé à la fin, le rapport reste exact.
 *
 * Le rapport est une liste de lignes ['bloc', 'statut', 'detail', 'raison'] destinée à
 * DemandeDonnees::setRapport() et au mail final.
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:too-many-methods
class AnonymisationService
{
    public const string SUPPRIME = 'supprime';
    public const string ANONYMISE = 'anonymise';
    public const string CONSERVE = 'conserve';
    public const string EN_ATTENTE = 'en_attente';
    public const string DESACTIVE = 'desactive';

    public const string PREFIXE_EMAIL = 'supprime-';

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Nombre de participations à un GN non terminé (date de fin, sinon de début, à venir ou aujourd'hui).
     */
    public function compterParticipationsAVenir(int $userId, ?DateTimeImmutable $now = null): int
    {
        $sql = 'SELECT COUNT(*) FROM participant p JOIN gn g ON g.id = p.gn_id' . ' WHERE p.user_id = :user AND COALESCE(g.date_fin, g.date_debut, :infini) >= :now';

        return (int) $this->connection->fetchOne($sql, [
            'user' => $userId,
            'infini' => '9999-12-31 00:00:00',
            'now' => ($now ?? new DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Personnages du compte repris par un autre joueur (relève ou substitution) : héritier.
     *
     * @return list<int>
     */
    public function personnagesAvecHeritier(int $userId): array
    {
        $sql =
            'SELECT DISTINCT pe.id FROM personnage pe'
            . ' JOIN participant px ON (px.personnage_releve_id = pe.id OR px.personnage_substitution_id = pe.id)'
            . ' WHERE pe.user_id = :user AND px.user_id <> :user';

        return array_map(intval(...), $this->connection->fetchFirstColumn($sql, ['user' => $userId]));
    }

    /** @return list<int> */
    public function personnagesDuCompte(int $userId): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM personnage WHERE user_id = :user ORDER BY id', ['user' => $userId]));
    }

    /**
     * @param list<DonneesBloc>              $blocs
     * @param array<int, PersonnageChoix>    $choixPersonnages choix par id de personnage
     *
     * @return list<array{bloc: string, statut: string, detail: string, raison: string}>
     */
    // @mago-expect lint:excessive-parameter-list
    public function executer(
        int $userId,
        array $blocs,
        array $choixPersonnages = [],
        PersonnageChoix $choixParDefaut = PersonnageChoix::CONSERVER,
        bool $simulation = false,
        ?DateTimeImmutable $now = null,
    ): array {
        // Une participation à venir bloque toute la demande : rien n'est modifié.
        $aVenir = $this->compterParticipationsAVenir($userId, $now);
        if ($aVenir > 0) {
            return [
                $this->ligne(
                    'demande',
                    self::EN_ATTENTE,
                    sprintf('%d participation(s) à un GN à venir', $aVenir),
                    'Contactez gestion@eveoniris.com pour annuler la participation, le traitement reprendra ensuite.',
                ),
            ];
        }

        // COMPTE toujours en dernier, pour lire l'ancien email avant de l'écraser.
        $ordre = array_values(array_filter(DonneesBloc::cases(), static fn (DonneesBloc $bloc): bool => in_array($bloc, $blocs, true)));
        usort($ordre, static fn (DonneesBloc $a, DonneesBloc $b): int => (DonneesBloc::COMPTE === $a) <=> (DonneesBloc::COMPTE === $b));

        $rapport = [];
        $this->connection->beginTransaction();

        try {
            foreach ($ordre as $bloc) {
                array_push($rapport, ...match ($bloc) {
                    DonneesBloc::IDENTITE => $this->identite($userId),
                    DonneesBloc::SANTE => $this->sante($userId),
                    DonneesBloc::COORDONNEES => $this->coordonnees($userId),
                    DonneesBloc::PERSONNAGES => $this->personnages($userId, $choixPersonnages, $choixParDefaut),
                    DonneesBloc::MESSAGES => $this->messages($userId),
                    DonneesBloc::BILLETTERIE => $this->billetterie($userId),
                    DonneesBloc::COMPTE => $this->compte($userId),
                });
            }

            $simulation ? $this->connection->rollBack() : $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        }

        return $rapport;
    }

    /**
     * Désactivation du compte sans effacement : la personne ne peut plus se connecter, ses données restent.
     *
     * @return array{bloc: string, statut: string, detail: string, raison: string}
     */
    public function desactiverCompte(int $userId): array
    {
        $n = $this->connection->executeStatement('UPDATE user SET isEnabled = 0 WHERE id = :user', ['user' => $userId]);

        return $this->ligne(
            DonneesBloc::COMPTE->value,
            self::DESACTIVE,
            $n > 0 ? 'Compte désactivé : connexion impossible, données conservées' : 'Compte introuvable',
            'Limitation du traitement à votre demande ; la réactivation passe par gestion@eveoniris.com',
        );
    }

    /**
     * Repli pour un personnage dont l'anonymisation est bloquée par un héritier sans réponse : le personnage
     * est détaché du compte et ses textes sont retirés, mais son nom est conservé car l'héritier en dépend.
     *
     * @return array{bloc: string, statut: string, detail: string, raison: string}
     */
    public function repliHeritier(int $personnageId): array
    {
        $this->connection->beginTransaction();

        try {
            $this->connection->executeStatement('UPDATE personnage SET user_id = NULL WHERE id = :id', ['id' => $personnageId]);
            $backgrounds = $this->retirerTextes($personnageId);
            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        }

        return $this->ligne(
            sprintf('%s #%d', DonneesBloc::PERSONNAGES->value, $personnageId),
            self::ANONYMISE,
            sprintf('Personnage détaché du compte, matériel, photo, trombine et %d background(s) retirés', $backgrounds),
            'Sans réponse sous 7 jours, personnage détaché de votre compte et textes retirés, nom conservé pour la continuité du jeu de l\'héritier',
        );
    }

    /** @return list<array{bloc: string, statut: string, detail: string, raison: string}> */
    private function identite(int $userId): array
    {
        $n = $this->connection->executeStatement('UPDATE etat_civil SET nom = NULL, prenom = NULL, prenom_usage = NULL, telephone = NULL, photo = NULL,'
        . ' date_naissance = NULL, personne_a_prevenir = NULL, tel_pap = NULL, fedegn = NULL'
        . ' WHERE id = (SELECT etat_civil_id FROM user WHERE id = :user)', ['user' => $userId]);

        return [
            $this->ligne(
                DonneesBloc::IDENTITE->value,
                $n > 0 ? self::ANONYMISE : self::CONSERVE,
                $n > 0 ? 'Nom, prénoms, téléphone, naissance, photo, personne à prévenir vidés' : 'Aucun état civil',
                $n > 0 ? '' : 'Rien à effacer',
            ),
            $this->ligne('fichiers_identite', self::EN_ATTENTE, 'Photo d\'identité sur disque', 'Suppression du fichier physique à traiter séparément (étape D4b)'),
        ];
    }

    /** @return list<array{bloc: string, statut: string, detail: string, raison: string}> */
    private function sante(int $userId): array
    {
        $this->connection->executeStatement('UPDATE etat_civil SET probleme_medicaux = NULL WHERE id = (SELECT etat_civil_id FROM user WHERE id = :user)', ['user' => $userId]);
        $restrictions = $this->connection->executeStatement('DELETE FROM user_has_restriction WHERE user_id = :user', ['user' => $userId]);
        $this->connection->executeStatement('UPDATE user SET restrictions_saisies_le = NULL WHERE id = :user', ['user' => $userId]);
        $this->connection->executeStatement('UPDATE participant SET couchage = NULL, special = NULL WHERE user_id = :user', ['user' => $userId]);

        return [
            $this->ligne(DonneesBloc::SANTE->value, self::SUPPRIME, sprintf('Problèmes médicaux, %d restriction(s) alimentaire(s), couchage et besoins spéciaux', $restrictions), ''),
        ];
    }

    /** @return list<array{bloc: string, statut: string, detail: string, raison: string}> */
    private function coordonnees(int $userId): array
    {
        $this->connection->executeStatement('UPDATE user SET email_contact = NULL, discord_pseudo = NULL, discord_id = NULL, ui_theme = NULL, trombineUrl = NULL, notification_email = 1'
        . ' WHERE id = :user', [
            'user' => $userId,
        ]);

        return [
            $this->ligne(DonneesBloc::COORDONNEES->value, self::SUPPRIME, 'Email de contact, Discord (liaison retirée), trombine et thème', ''),
            $this->ligne('discord_roles', self::EN_ATTENTE, 'Rôles Discord déjà attribués', 'Retrait des rôles par la synchronisation du bot (app discord:sync --apply)'),
            ...$this->empruntsMateriel($userId),
        ];
    }

    /**
     * Les coordonnées laissées pour emprunter du matériel servent en cas de litige : EmpruntsStockService les efface ensuite.
     *
     * @return list<array{bloc: string, statut: string, detail: string, raison: string}>
     */
    private function empruntsMateriel(int $userId): array
    {
        $n =
            (int) $this->connection->fetchOne('SELECT (SELECT COUNT(*) FROM stock_emprunt WHERE emprunteur_id = :user) + (SELECT COUNT(*) FROM stock_panier WHERE emprunteur_id = :user AND emprunt_id IS NULL AND nom_emprunteur IS NOT NULL)', [
                'user' => $userId,
            ]);

        return (
            0 === $n
                ? []
                : [
                    $this->ligne(
                        'emprunts_materiel',
                        self::CONSERVE,
                        sprintf('Coordonnées de %d emprunt(s) de matériel', $n),
                        sprintf('Effacées automatiquement %d mois après votre dernière activité, une fois le matériel rendu et tout litige clos', EmpruntsStockService::MOIS),
                    ),
                ]
        );
    }

    /**
     * @param array<int, PersonnageChoix> $choix
     *
     * @return list<array{bloc: string, statut: string, detail: string, raison: string}>
     */
    private function personnages(int $userId, array $choix, PersonnageChoix $choixParDefaut): array
    {
        $avecHeritier = $this->personnagesAvecHeritier($userId);
        $lignes = [];

        foreach ($this->personnagesDuCompte($userId) as $id) {
            $choisi = $choix[$id] ?? $choixParDefaut;
            $bloc = sprintf('%s #%d', DonneesBloc::PERSONNAGES->value, $id);

            if ($choisi->bloqueSiHeritier() && in_array($id, $avecHeritier, true)) {
                $lignes[] = $this->ligne(
                    $bloc,
                    self::EN_ATTENTE,
                    $choisi->libelle(),
                    'Héritier : en attente que le joueur de l\'héritier fasse la même demande. Contactez-le ou gestion@eveoniris.com, ou choisissez une autre option.',
                );

                continue;
            }

            $lignes[] = match ($choisi) {
                PersonnageChoix::CONSERVER => $this->ligne($bloc, self::CONSERVE, 'Conservé tel quel', 'Choix de la personne'),
                PersonnageChoix::DELIER => $this->delier($id, $bloc),
                PersonnageChoix::SUPPRIMER_TEXTES => $this->supprimerTextes($id, $bloc),
                PersonnageChoix::ANONYMISER => $this->anonymiserPersonnage($id, $bloc),
            };
        }

        return $lignes ?: [$this->ligne(DonneesBloc::PERSONNAGES->value, self::CONSERVE, 'Aucun personnage rattaché au compte', '')];
    }

    /** @return array{bloc: string, statut: string, detail: string, raison: string} */
    private function delier(int $id, string $bloc): array
    {
        $this->connection->executeStatement('UPDATE personnage SET user_id = NULL WHERE id = :id', ['id' => $id]);

        return $this->ligne($bloc, self::ANONYMISE, 'Personnage détaché du compte, textes conservés', '');
    }

    /** @return array{bloc: string, statut: string, detail: string, raison: string} */
    private function supprimerTextes(int $id, string $bloc): array
    {
        $backgrounds = $this->retirerTextes($id);

        return $this->ligne($bloc, self::SUPPRIME, sprintf('Matériel, photo, trombine et %d background(s)', $backgrounds), '');
    }

    /** @return array{bloc: string, statut: string, detail: string, raison: string} */
    private function anonymiserPersonnage(int $id, string $bloc): array
    {
        $this->retirerTextes($id);
        $this->connection->executeStatement("UPDATE personnage SET nom = CONCAT('Personnage #', id), surnom = NULL, user_id = NULL WHERE id = :id", ['id' => $id]);

        return $this->ligne($bloc, self::ANONYMISE, 'Nom remplacé, détaché du compte, textes et photo retirés', '');
    }

    /** Photo et trombine passent à '' : les getters de Personnage sont typés string. */
    private function retirerTextes(int $personnageId): int
    {
        $this->connection->executeStatement("UPDATE personnage SET materiel = NULL, photo = '', trombineUrl = '' WHERE id = :id", ['id' => $personnageId]);

        return (int) $this->connection->executeStatement('DELETE FROM personnage_background WHERE personnage_id = :id', ['id' => $personnageId]);
    }

    /** @return list<array{bloc: string, statut: string, detail: string, raison: string}> */
    private function messages(int $userId): array
    {
        $recus = $this->connection->executeStatement('DELETE FROM message WHERE destinataire = :user', ['user' => $userId]);
        $envoyes = $this->connection->executeStatement('UPDATE message SET auteur = NULL WHERE auteur = :user', ['user' => $userId]);
        $notifications = $this->connection->executeStatement('DELETE FROM notification WHERE user_id = :user', ['user' => $userId]);

        return [
            $this->ligne(
                DonneesBloc::MESSAGES->value,
                self::SUPPRIME,
                sprintf('%d message(s) reçu(s) supprimé(s), %d message(s) envoyé(s) dont l\'auteur est retiré, %d notification(s)', $recus, $envoyes, $notifications),
                '',
            ),
        ];
    }

    /** @return list<array{bloc: string, statut: string, detail: string, raison: string}> */
    private function billetterie(int $userId): array
    {
        $n = $this->connection->executeStatement('UPDATE billet_sync SET email = NULL, nom = NULL, raw_data = NULL WHERE user_id = :user', ['user' => $userId]);

        return [
            $this->ligne(
                DonneesBloc::BILLETTERIE->value,
                self::ANONYMISE,
                sprintf('%d billet(s) synchronisé(s) : email, nom et données brutes vidés', $n),
                'Références techniques HelloAsso (commande, transaction), montant et date conservés : justificatifs comptables',
            ),
        ];
    }

    /** @return list<array{bloc: string, statut: string, detail: string, raison: string}> */
    private function compte(int $userId): array
    {
        $ligne = $this->connection->fetchAssociative('SELECT email, username FROM user WHERE id = :user', ['user' => $userId]);
        $logs = $this->ligne('logs_securite', self::CONSERVE, 'Historique de connexion et journal d\'actions', 'Conservés 5 ans après la fin de la relation (sécurité), purge automatique');

        if (false === $ligne) {
            return [$this->ligne(DonneesBloc::COMPTE->value, self::CONSERVE, 'Compte introuvable', ''), $logs];
        }

        if (str_starts_with((string) $ligne['email'], self::PREFIXE_EMAIL)) {
            return [$this->ligne(DonneesBloc::COMPTE->value, self::CONSERVE, 'Compte déjà clôturé', 'Idempotence'), $logs];
        }

        $anciens = array_values(array_filter([(string) $ligne['email'], (string) $ligne['username']], static fn (string $v): bool => '' !== $v));

        $this->connection->executeStatement('UPDATE user SET email = :email, username = :username, password = :secret, pwd = :secret,'
        . ' confirmationToken = NULL, isEnabled = 0, email_contact = NULL, discord_pseudo = NULL, discord_id = NULL,'
        . ' trombineUrl = NULL, notification_email = 1 WHERE id = :user', [
            'email' => sprintf('%s%d@invalid', self::PREFIXE_EMAIL, $userId),
            'username' => sprintf('%s%d', self::PREFIXE_EMAIL, $userId),
            'secret' => bin2hex(random_bytes(32)),
            'user' => $userId,
        ]);

        $this->connection->executeStatement('UPDATE api_client SET active = 0, secret_hash = :secret WHERE user_id = :user', ['secret' => bin2hex(random_bytes(32)), 'user' => $userId]);

        $jetons = 0;
        if ([] !== $anciens) {
            $jetons = (int) $this->connection->executeStatement('DELETE FROM refresh_tokens WHERE username IN (:anciens)', ['anciens' => $anciens], ['anciens' => ArrayParameterType::STRING]);
        }

        return [
            $this->ligne(
                DonneesBloc::COMPTE->value,
                self::ANONYMISE,
                sprintf('Email et pseudo remplacés, connexion désactivée, clés d\'API révoquées, %d jeton(s) de session supprimé(s)', $jetons),
                'Le compte reste en base (clés étrangères) mais n\'est plus identifiable',
            ),
            $logs,
        ];
    }

    /** @return array{bloc: string, statut: string, detail: string, raison: string} */
    private function ligne(string $bloc, string $statut, string $detail, string $raison): array
    {
        return ['bloc' => $bloc, 'statut' => $statut, 'detail' => $detail, 'raison' => $raison];
    }
}
