<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use App\Entity\DemandeDonnees;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use App\Enum\DonneesBloc;
use App\Enum\PersonnageChoix;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Purge des comptes inactifs (RGPD) : alerte par mail, puis anonymisation complète si la personne ne se
 * manifeste pas.
 *
 * Règles (décisions de gestion du 2026-12-16) :
 * - compte « vide » (sans état civil ou sans personnage) : alerte 11 mois après la dernière manifestation,
 *   anonymisation à 12 mois ; compte de joueur (état civil et personnage) : alerte à 4 ans 11 mois, 5 ans ;
 * - jamais d'anonymisation sans alerte réussie, et au plus tôt 30 jours après l'alerte ;
 * - une alerte antérieure au seuil d'alerte du profil actuel ne compte pas (profil changé depuis) ;
 * - exclus : rôle autre que ROLE_USER / ROLE_BETA_TEST, participation à un GN à venir, demande de données
 *   ouverte, compte déjà anonymisé. Un compte désactivé reste soumis au délai ;
 * - l'anonymisation porte sur tous les blocs, personnages déliés (nom et textes conservés), et laisse une
 *   ligne au registre des demandes (type inactivité, exécutée).
 *
 * Une erreur sur un compte ne bloque pas les autres. Le lot borne le total des alertes et anonymisations.
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
// @mago-expect lint:too-many-methods
class ComptesInactifsService
{
    public const string PROFIL_VIDE = 'vide';
    public const string PROFIL_JOUEUR = 'joueur';

    public const string ALERTER = 'alerter';
    public const string ANONYMISER = 'anonymiser';
    public const string ATTENDRE = 'attendre';
    public const string EXCLU_ROLE = 'exclu_role';
    public const string EXCLU_GN_A_VENIR = 'exclu_gn_a_venir';
    public const string EXCLU_DEMANDE_OUVERTE = 'exclu_demande_ouverte';
    public const string SANS_ADRESSE = 'sans_adresse';

    /** Délais par profil : alerte puis anonymisation, depuis la dernière manifestation. */
    public const array DELAIS = [
        self::PROFIL_VIDE => ['alerte' => 'P11M', 'action' => 'P12M'],
        self::PROFIL_JOUEUR => ['alerte' => 'P4Y11M', 'action' => 'P5Y'],
    ];

    /** Délai minimal entre l'alerte et l'anonymisation. */
    public const string DELAI_APRES_ALERTE = 'P30D';

    /** Seuls ces rôles laissent un compte dans la purge. */
    public const array ROLES_PURGEABLES = ['ROLE_USER', 'ROLE_BETA_TEST'];

    /** Lignes de rapport « en attente » par nature, qui ne rendent pas l'exécution partielle. */
    private const array LIGNES_PERMANENTES = ['fichiers_identite', 'discord_roles'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AnonymisationService $anonymisation,
        private readonly DemandeDonneesService $demandes,
        private readonly DemandeDonneesMailer $mailer,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Comptes concernés, regroupés par décision et triés du plus ancien au plus récent.
     *
     * @return array<string, list<CompteInactif>>
     */
    public function analyser(DateTimeImmutable $now): array
    {
        $resultat = array_fill_keys([self::ANONYMISER, self::ALERTER, self::ATTENDRE, self::SANS_ADRESSE, self::EXCLU_ROLE, self::EXCLU_GN_A_VENIR, self::EXCLU_DEMANDE_OUVERTE], []);

        foreach ($this->candidats($now) as $ligne) {
            $compte = $this->classer($ligne, $now);
            if ($compte instanceof CompteInactif) {
                $resultat[$compte->decision][] = $compte;
            }
        }

        return $resultat;
    }

    /**
     * Anonymise les comptes arrivés à échéance puis envoie les alertes, dans la limite du lot.
     * En simulation, rien n'est écrit ni envoyé : seuls les comptes qui seraient traités sont listés.
     *
     * @return array{analyse: array<string, list<CompteInactif>>, anonymises: list<int>, alertes: list<int>, erreurs: array<int, string>}
     */
    public function purger(DateTimeImmutable $now, bool $appliquer, int $lot): array
    {
        $analyse = $this->analyser($now);
        $bilan = ['analyse' => $analyse, 'anonymises' => [], 'alertes' => [], 'erreurs' => []];
        $restant = max(0, $lot);

        foreach ([self::ANONYMISER => 'anonymises', self::ALERTER => 'alertes'] as $decision => $cle) {
            foreach ($analyse[$decision] as $compte) {
                if ($restant <= 0) {
                    break 2;
                }

                --$restant;

                try {
                    if ($appliquer) {
                        self::ANONYMISER === $decision ? $this->anonymiser($compte, $now) : $this->alerter($compte, $now);
                    }

                    $bilan[$cle][] = $compte->id;
                } catch (Throwable $e) {
                    $this->logger->error('Purge des comptes inactifs en échec', ['user' => $compte->id, 'decision' => $decision, 'exception' => $e]);
                    $bilan['erreurs'][$compte->id] = (new \ReflectionClass($e))->getShortName();
                } finally {
                    if ($appliquer) {
                        $this->entityManager->clear();
                    }
                }

                // Un échec d'écriture ferme l'EntityManager : les comptes suivants attendront le prochain passage.
                if (!$this->entityManager->isOpen()) {
                    break 2;
                }
            }
        }

        return $bilan;
    }

    /** Envoie l'alerte, puis seulement si l'envoi a réussi, note sa date sur le compte. */
    public function alerter(CompteInactif $compte, DateTimeImmutable $now): void
    {
        $user = $this->entityManager->find(User::class, $compte->id);
        $adresse = $user?->getAdresseDeContact();
        if (!$user instanceof User || null === $adresse || !$compte->echeance instanceof DateTimeImmutable) {
            throw new RuntimeException('Compte introuvable ou sans adresse valide.');
        }

        $this->mailer->envoyerAlerteInactivite($user, $adresse, $compte->echeance, self::PROFIL_JOUEUR === $compte->profil, $compte->desactive);

        $this->entityManager->getConnection()->executeStatement('UPDATE user SET alerte_inactivite_at = :now WHERE id = :user', [
            'now' => $now->format('Y-m-d H:i:s'),
            'user' => $compte->id,
        ]);
    }

    /**
     * Anonymise tous les blocs (personnages déliés) et inscrit l'opération au registre, dans une seule
     * transaction. L'empreinte de l'email est calculée avant l'anonymisation.
     */
    public function anonymiser(CompteInactif $compte, DateTimeImmutable $now): DemandeDonnees
    {
        $connection = $this->entityManager->getConnection();
        $email = $connection->fetchOne('SELECT email FROM user WHERE id = :user', ['user' => $compte->id]);
        if (false === $email) {
            throw new RuntimeException('Compte introuvable.');
        }

        $pseudonyme = $this->demandes->pseudonymiser((string) $email);
        $connection->beginTransaction();

        try {
            $this->verifierInchange($compte);
            $rapport = $this->anonymisation->executer($compte->id, DonneesBloc::cases(), [], PersonnageChoix::DELIER, false, $now);
            if ('demande' === ($rapport[0]['bloc'] ?? null)) {
                throw new RuntimeException('Participation à un GN à venir : rien n\'a été modifié.');
            }

            $demande = new DemandeDonnees(DemandeDonneesType::INACTIVITE, $pseudonyme, $this->entityManager->getReference(User::class, $compte->id), $now);
            $demande->setPerimetre([
                'blocs' => array_map(static fn (DonneesBloc $bloc): string => $bloc->value, DonneesBloc::cases()),
                'personnages' => [],
                'personnage_par_defaut' => PersonnageChoix::DELIER->value,
                'export_avant' => false,
                'motif' => 'inactivite',
                'profil' => $compte->profil,
                'derniere_manifestation' => $compte->derniereManifestation?->format('Y-m-d H:i:s'),
                'alerte_le' => $compte->alerte?->format('Y-m-d H:i:s'),
            ]);
            $demande->confirmer($now);
            // Même format que les autres demandes : une liste de lignes (le setter est typé en tableau associatif).
            // @mago-expect analysis:invalid-argument
            $demande->setRapport($rapport);
            $demande->marquerExecutee($this->partielle($rapport), null, $now);

            $this->entityManager->persist($demande);
            $this->entityManager->flush();
            $connection->commit();
        } catch (Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $e;
        }

        return $demande;
    }

    /**
     * Le compte est verrouillé puis relu : une manifestation (qui efface l'alerte) ou une demande de données
     * survenue depuis l'analyse annule l'anonymisation.
     */
    private function verifierInchange(CompteInactif $compte): void
    {
        $etat = $this->entityManager->getConnection()->fetchAssociative(
            'SELECT u.derniere_manifestation_at AS derniere, u.alerte_inactivite_at AS alerte,'
            . ' EXISTS (SELECT 1 FROM demande_donnees d WHERE d.user_id = u.id AND d.statut NOT IN (:termines)) AS demande_ouverte'
            . ' FROM user u WHERE u.id = :user FOR UPDATE',
            ['user' => $compte->id, 'termines' => self::statutsTermines()],
            ['termines' => ArrayParameterType::STRING],
        );

        $inchange =
            false !== $etat
            && !(bool) $etat['demande_ouverte']
            && self::memeDate(self::date($etat['derniere']), $compte->derniereManifestation)
            && self::memeDate(self::date($etat['alerte']), $compte->alerte);
        if (!$inchange) {
            throw new RuntimeException('Compte modifié depuis l\'analyse (manifestation ou demande) : rien n\'a été modifié.');
        }
    }

    /**
     * Comptes jamais vus, ou vus avant le plus court seuil d'alerte, ou déjà alertés ; hors comptes anonymisés.
     *
     * @return list<array<string, mixed>>
     */
    private function candidats(DateTimeImmutable $now): array
    {
        $seuil = $now->sub(new DateInterval(self::DELAIS[self::PROFIL_VIDE]['alerte']));
        $sql =
            'SELECT u.id, u.roles, u.isEnabled AS actif, u.derniere_manifestation_at AS derniere, u.alerte_inactivite_at AS alerte,'
            . ' (u.etat_civil_id IS NOT NULL) AS etat_civil,'
            . ' (u.personnage_id IS NOT NULL OR EXISTS (SELECT 1 FROM personnage pe WHERE pe.user_id = u.id)) AS personnage,'
            . ' EXISTS (SELECT 1 FROM participant p JOIN gn g ON g.id = p.gn_id WHERE p.user_id = u.id AND COALESCE(g.date_fin, g.date_debut, :infini) >= :now) AS gn_a_venir,'
            . ' EXISTS (SELECT 1 FROM demande_donnees d WHERE d.user_id = u.id AND d.statut NOT IN (:termines)) AS demande_ouverte'
            . ' FROM user u'
            . ' WHERE NOT (u.email LIKE :prefixe AND u.email LIKE :invalide)'
            . ' AND (u.derniere_manifestation_at IS NULL OR u.derniere_manifestation_at <= :seuil OR u.alerte_inactivite_at IS NOT NULL)'
            . ' ORDER BY u.derniere_manifestation_at IS NOT NULL, u.derniere_manifestation_at, u.id';

        return $this->entityManager->getConnection()->fetchAllAssociative(
            $sql,
            [
                'infini' => '9999-12-31 00:00:00',
                'now' => $now->format('Y-m-d H:i:s'),
                'termines' => self::statutsTermines(),
                'prefixe' => AnonymisationService::PREFIXE_EMAIL . '%',
                'invalide' => '%@invalid',
                'seuil' => $seuil->format('Y-m-d H:i:s'),
            ],
            ['termines' => ArrayParameterType::STRING],
        );
    }

    /** @param array<string, mixed> $ligne */
    private function classer(array $ligne, DateTimeImmutable $now): ?CompteInactif
    {
        $id = (int) $ligne['id'];
        $derniere = self::date($ligne['derniere']);
        $alerte = self::date($ligne['alerte']);
        $profil = (bool) $ligne['etat_civil'] && (bool) $ligne['personnage'] ? self::PROFIL_JOUEUR : self::PROFIL_VIDE;
        $desactive = !(bool) $ligne['actif'];

        $exclusion = match (true) {
            !self::rolesPurgeables((string) $ligne['roles']) => self::EXCLU_ROLE,
            (bool) $ligne['gn_a_venir'] => self::EXCLU_GN_A_VENIR,
            (bool) $ligne['demande_ouverte'] => self::EXCLU_DEMANDE_OUVERTE,
            default => null,
        };
        if (null !== $exclusion) {
            return new CompteInactif($id, $exclusion, $profil, $derniere, $alerte, null, $desactive);
        }

        $delaiAlerte = new DateInterval(self::DELAIS[$profil]['alerte']);
        $delaiAction = new DateInterval(self::DELAIS[$profil]['action']);
        $apresAlerte = new DateInterval(self::DELAI_APRES_ALERTE);

        // Une alerte envoyée avant le seuil d'alerte du profil actuel (profil changé depuis) ne compte pas.
        $alerteValide = $alerte instanceof DateTimeImmutable && (!$derniere instanceof DateTimeImmutable || $alerte >= $derniere->add($delaiAlerte));

        if ($alerteValide) {
            $echeance = max($derniere?->add($delaiAction) ?? $alerte, $alerte->add($apresAlerte));

            return new CompteInactif($id, $now >= $echeance ? self::ANONYMISER : self::ATTENDRE, $profil, $derniere, $alerte, $echeance, $desactive);
        }

        if ($derniere instanceof DateTimeImmutable && $now < $derniere->add($delaiAlerte)) {
            return null;
        }

        $echeance = max($derniere?->add($delaiAction) ?? $now, $now->add($apresAlerte));
        $decision = $this->adresseValide($id) ? self::ALERTER : self::SANS_ADRESSE;

        return new CompteInactif($id, $decision, $profil, $derniere, null, $echeance, $desactive);
    }

    private function adresseValide(int $id): bool
    {
        $ligne = $this->entityManager->getConnection()->fetchAssociative('SELECT email, email_contact FROM user WHERE id = :user', ['user' => $id]);

        foreach ([$ligne['email_contact'] ?? null, $ligne['email'] ?? null] as $adresse) {
            if (false !== filter_var(trim((string) $adresse), \FILTER_VALIDATE_EMAIL)) {
                return true;
            }
        }

        return false;
    }

    /** Même lecture que User::getRoles() : ROLE_USER est toujours ajouté. */
    private static function rolesPurgeables(string $json): bool
    {
        $decode = json_decode($json, true);
        $roles = array_filter(is_array($decode) ? $decode : [], is_string(...));

        return [] === array_diff($roles, self::ROLES_PURGEABLES);
    }

    /** @param list<array{bloc: string, statut: string, detail: string, raison: string}> $rapport */
    private function partielle(array $rapport): bool
    {
        foreach ($rapport as $ligne) {
            if (AnonymisationService::EN_ATTENTE === $ligne['statut'] && !in_array($ligne['bloc'], self::LIGNES_PERMANENTES, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function statutsTermines(): array
    {
        return array_values(array_map(
            static fn (DemandeDonneesStatut $statut): string => $statut->value,
            array_filter(DemandeDonneesStatut::cases(), static fn (DemandeDonneesStatut $statut): bool => $statut->estTerminee()),
        ));
    }

    private static function memeDate(?DateTimeImmutable $a, ?DateTimeImmutable $b): bool
    {
        return $a?->format('Y-m-d H:i:s') === $b?->format('Y-m-d H:i:s');
    }

    private static function date(mixed $valeur): ?DateTimeImmutable
    {
        return null === $valeur || '' === $valeur ? null : new DateTimeImmutable((string) $valeur);
    }
}
