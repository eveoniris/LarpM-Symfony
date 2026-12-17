<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use App\Entity\DemandeDonnees;
use App\Entity\DemandeDonneesScenariste;
use App\Entity\ExportDonnees;
use App\Entity\Notification;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use App\Enum\DonneesBloc;
use App\Enum\PersonnageChoix;
use App\Repository\DemandeDonneesRepository;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Exécution des demandes d'effacement et de désactivation confirmées (commande quotidienne).
 *
 * Règles (décisions de gestion) :
 * - rétractation de 24 h après confirmation (sauf désactivation) ;
 * - avec export préalable, l'effacement attend le téléchargement, l'expiration ou la révocation du lien ;
 * - participation à un GN à venir : la demande est suspendue, relancée tous les 7 jours, rien n'est modifié ;
 * - personnage bloqué par un héritier : le reste est traité, la clôture du compte est différée, puis repli
 *   après 7 jours (détaché du compte, textes retirés, nom conservé) ;
 * - les scénaristes concernés sont notifiés après un effacement qui touche des personnages.
 *
 * Idempotent : une demande terminée n'est jamais retraitée, une relance n'est envoyée qu'à l'échéance.
 */
// @mago-expect lint:too-many-methods
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
class TraitementDemandesService
{
    /** Lignes de rapport qui restent « en attente » par nature et n'empêchent pas la demande d'être exécutée. */
    private const array LIGNES_PERMANENTES = ['fichiers_identite', 'discord_roles'];

    private const string BLOCAGE_PARTICIPATION = 'participation';
    private const string BLOCAGE_HERITIER = 'heritier';

    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DemandeDonneesRepository $repository,
        private readonly AnonymisationService $anonymisation,
        private readonly DemandeDonneesMailer $mailer,
        private readonly LoggerInterface $logger,
        private readonly ?DemandeDonneesService $demandes = null,
    ) {
    }

    /**
     * @return list<ResultatTraitement>
     */
    public function traiter(DateTimeImmutable $now, bool $appliquer = false): array
    {
        $resultats = [];

        foreach ($this->repository->findATraiter($now) as $demande) {
            try {
                $resultats[] = $this->traiterUne($demande, $now, $appliquer);
            } catch (\Throwable $e) {
                $this->logger->error('Traitement RGPD en échec', ['demande' => $demande->getReference(), 'exception' => $e]);
                $resultats[] = $this->resultat($demande, ResultatTraitement::ERREUR, 'erreur de traitement', $e->getMessage());
            }
        }

        return $resultats;
    }

    public function traiterUne(DemandeDonnees $demande, DateTimeImmutable $now, bool $appliquer): ResultatTraitement
    {
        $user = $demande->getUser();
        if (!$user instanceof User || null === $user->getId()) {
            return $this->resultat($demande, ResultatTraitement::IGNOREE, 'compte introuvable, rien à faire');
        }

        if (!in_array($demande->getStatut(), [DemandeDonneesStatut::CONFIRMEE, DemandeDonneesStatut::SUSPENDUE], true)) {
            return $this->resultat($demande, ResultatTraitement::IGNOREE, 'demande non traitable dans ce statut');
        }

        $avant = $demande->getStatut()->libelle();
        $resultat = match ($demande->getType()) {
            DemandeDonneesType::DESACTIVATION => $this->desactiver($demande, $user, $now, $appliquer),
            DemandeDonneesType::EFFACEMENT_PARTIEL, DemandeDonneesType::EFFACEMENT_TOTAL => $this->effacer($demande, $user, $now, $appliquer),
            DemandeDonneesType::EXPORT => $this->exporter($demande, $user, $now, $appliquer),
            DemandeDonneesType::INACTIVITE => $this->resultat($demande, ResultatTraitement::IGNOREE, 'une anonymisation pour inactivité est exécutée par app:comptes:purger'),
        };

        return $resultat->avecStatutAvant($avant);
    }

    /**
     * Export seul resté « confirmé » : sa génération a échoué à la confirmation (traitement manuel uniquement,
     * la commande quotidienne ne prend pas les exports). La personne a déjà confirmé, on régénère et on envoie le lien.
     */
    private function exporter(DemandeDonnees $demande, User $user, DateTimeImmutable $now, bool $appliquer): ResultatTraitement
    {
        if (DemandeDonneesStatut::CONFIRMEE !== $demande->getStatut() || !$this->demandes instanceof DemandeDonneesService) {
            return $this->resultat($demande, ResultatTraitement::IGNOREE, 'un export est exécuté à la confirmation');
        }

        if (!$appliquer) {
            return $this->resultat($demande, ResultatTraitement::EXECUTEE, 'générerait l\'export non produit à la confirmation');
        }

        $genere = $this->demandes->executerExport($demande, $now);
        $erreurs = [];
        $this->envoyerSansEchec($erreurs, fn () => $this->mailer->envoyerExportPret($user, $demande, $genere['export'], $genere['jeton']));

        return $this->resultat($demande, ResultatTraitement::EXECUTEE, 'export généré, lien envoyé à la personne', $this->erreurs($erreurs));
    }

    private function desactiver(DemandeDonnees $demande, User $user, DateTimeImmutable $now, bool $appliquer): ResultatTraitement
    {
        if (!$appliquer) {
            return $this->resultat($demande, ResultatTraitement::EXECUTEE, 'désactiverait le compte (aucune attente de rétractation ni de GN à venir)');
        }

        $email = $user->getEmail();
        $beta = $user->isUiBeta();
        $rapport = [$this->anonymisation->desactiverCompte((int) $user->getId())];
        $erreur = $this->terminer($demande, $rapport, $email, $beta, $now);

        return $this->resultat($demande, ResultatTraitement::EXECUTEE, 'compte désactivé', $erreur);
    }

    private function effacer(DemandeDonnees $demande, User $user, DateTimeImmutable $now, bool $appliquer): ResultatTraitement
    {
        $userId = (int) $user->getId();
        $suspendue = DemandeDonneesStatut::SUSPENDUE === $demande->getStatut();

        if (!$suspendue && !$demande->peutEtreExecutee($now)) {
            return $this->resultat($demande, ResultatTraitement::ATTEND_RETRACTATION, sprintf('attend la rétractation (jusqu\'au %s)', $demande->getExecutableApres()?->format('d/m/Y H:i')));
        }

        if (true === ($demande->getPerimetre()['export_avant'] ?? false) && $this->sansExport($demande) && $this->demandes instanceof DemandeDonneesService) {
            return $this->genererExportManquant($demande, $user, $now, $appliquer);
        }

        if (true === ($demande->getPerimetre()['export_avant'] ?? false) && !$this->exportLibere($demande, $now)) {
            return $this->resultat($demande, ResultatTraitement::ATTEND_EXPORT, 'attend le téléchargement de l\'export (ou son expiration, ou sa révocation)');
        }

        $aVenir = $this->anonymisation->compterParticipationsAVenir($userId, $now);
        if ($aVenir > 0) {
            return $this->bloquerParParticipation($demande, $user, $aVenir, $now, $appliquer);
        }

        $blocs = $this->blocs($demande);
        $choix = $this->choix($demande);
        $defaut = $this->choixParDefaut($demande);
        $bloques = $this->personnagesBloques($userId, $blocs, $choix, $defaut);
        $heritierEnCours = $suspendue && self::BLOCAGE_HERITIER === ($demande->getPerimetre()['blocage'] ?? null);

        if ([] !== $bloques && $heritierEnCours) {
            if (!$demande->estARelancer($now)) {
                return $this->resultat($demande, ResultatTraitement::ATTEND_HERITIER, sprintf('suspendue : héritier, repli le %s', $demande->getRelanceLe()?->format('d/m/Y')));
            }

            return $this->replier($demande, $user, $blocs, $bloques, $now, $appliquer);
        }

        return $this->executer($demande, $user, $blocs, $choix, $defaut, $bloques, $now, $appliquer);
    }

    private function sansExport(DemandeDonnees $demande): bool
    {
        return 0 === $this->entityManager->getRepository(ExportDonnees::class)->count(['demande' => $demande]);
    }

    /**
     * Export préalable demandé mais jamais produit (échec à la confirmation) : sans lui, l'effacement attendrait
     * indéfiniment. On le génère et l'envoie ; l'effacement attend ensuite son téléchargement comme d'habitude.
     */
    private function genererExportManquant(DemandeDonnees $demande, User $user, DateTimeImmutable $now, bool $appliquer): ResultatTraitement
    {
        if (!$appliquer || !$this->demandes instanceof DemandeDonneesService) {
            return $this->resultat($demande, ResultatTraitement::ATTEND_EXPORT, 'générerait l\'export préalable manquant, puis attendrait son téléchargement');
        }

        $genere = $this->demandes->executerExport($demande, $now);
        $erreurs = [];
        $this->envoyerSansEchec($erreurs, fn () => $this->mailer->envoyerExportPret($user, $demande, $genere['export'], $genere['jeton'], true));

        return $this->resultat($demande, ResultatTraitement::ATTEND_EXPORT, 'export préalable manquant généré et envoyé, l\'effacement attend son téléchargement', $this->erreurs($erreurs));
    }

    /** L'export préalable a été téléchargé, ou son lien est expiré ou révoqué. Sans export du tout, on attend (prudence). */
    private function exportLibere(DemandeDonnees $demande, DateTimeImmutable $now): bool
    {
        $exports = $this->entityManager->getRepository(ExportDonnees::class)->findBy(['demande' => $demande]);

        foreach ($exports as $export) {
            if ($export->getTelechargements() > 0 || !$export->estValide($now)) {
                return true;
            }
        }

        return false;
    }

    private function bloquerParParticipation(DemandeDonnees $demande, User $user, int $aVenir, DateTimeImmutable $now, bool $appliquer): ResultatTraitement
    {
        $relance = DemandeDonneesStatut::SUSPENDUE === $demande->getStatut();

        if ($relance && !$demande->estARelancer($now)) {
            return $this->resultat($demande, ResultatTraitement::ATTEND_RELANCE, sprintf('suspendue : participation à venir, relance le %s', $demande->getRelanceLe()?->format('d/m/Y')));
        }

        if (!$appliquer) {
            return $this->resultat($demande, ResultatTraitement::SUSPENDUE_PARTICIPATION, $relance ? 'relancerait : participation à venir' : 'suspendue : participation à venir');
        }

        $demande->setPerimetre(['blocage' => self::BLOCAGE_PARTICIPATION] + $demande->getPerimetre());
        $demande->suspendre($now);
        $this->entityManager->flush();

        $erreurs = [];
        $this->envoyerSansEchec($erreurs, fn () => $this->mailer->envoyerSuspensionParticipation($user, $demande, $relance));
        $this->envoyerSansEchec($erreurs, fn () => $this->mailer->envoyerAlerteGestion($demande, $aVenir, $relance));

        return $this->resultat($demande, ResultatTraitement::SUSPENDUE_PARTICIPATION, $relance ? 'relancée : participation à venir' : 'suspendue : participation à venir', $this->erreurs($erreurs));
    }

    /**
     * @param list<DonneesBloc>           $blocs
     * @param array<int, PersonnageChoix> $choix
     * @param list<int>                   $bloques personnages dont l'anonymisation est bloquée par un héritier
     */
    // @mago-expect lint:excessive-parameter-list
    private function executer(DemandeDonnees $demande, User $user, array $blocs, array $choix, PersonnageChoix $defaut, array $bloques, DateTimeImmutable $now, bool $appliquer): ResultatTraitement
    {
        $userId = (int) $user->getId();
        // La clôture du compte attend tant qu'un personnage est bloqué : la personne garde l'accès à son compte et son adresse.
        $effectifs = [] === $bloques ? $blocs : array_values(array_filter($blocs, static fn (DonneesBloc $b): bool => DonneesBloc::COMPTE !== $b));
        $compteDiffere = [] !== $bloques && in_array(DonneesBloc::COMPTE, $blocs, true);

        if (!$appliquer) {
            $this->anonymisation->executer($userId, $effectifs, $choix, $defaut, true, $now);

            return [] === $bloques
                ? $this->resultat($demande, ResultatTraitement::EXECUTEE, sprintf('exécuterait %d bloc(s)', count($effectifs)))
                : $this->resultat($demande, ResultatTraitement::SUSPENDUE_HERITIER, sprintf('exécuterait %d bloc(s) puis suspendue : héritier (%d personnage(s))', count($effectifs), count($bloques)));
        }

        $email = $user->getEmail();
        $beta = $user->isUiBeta();
        $affectes = $this->personnagesAffectes($userId, $effectifs, $choix, $defaut, $bloques);

        $rapport = $this->anonymisation->executer($userId, $effectifs, $choix, $defaut, false, $now);
        if (1 === count($rapport) && 'demande' === $rapport[0]['bloc']) {
            // Garde-fou : une participation est apparue entre le contrôle et l'exécution, rien n'a été modifié.
            return $this->resultat($demande, ResultatTraitement::ATTEND_RELANCE, 'participation à venir détectée à l\'exécution, rien modifié');
        }

        $rapport = $this->fusionner($demande->getRapport() ?? [], $rapport);

        if ([] !== $bloques) {
            if ($compteDiffere) {
                $rapport[] = [
                    'bloc' => DonneesBloc::COMPTE->value,
                    'statut' => AnonymisationService::EN_ATTENTE,
                    'detail' => 'Clôture du compte différée',
                    'raison' => 'Des personnages sont bloqués par un héritier, le compte reste ouvert pour que vous puissiez répondre',
                ];
            }

            $demande->setPerimetre(['blocage' => self::BLOCAGE_HERITIER] + array_diff_key($demande->getPerimetre(), ['blocage' => 1]));
            $demande->setRapport($rapport);
            $demande->suspendre($now);
            $this->entityManager->flush();

            $erreurs = [];
            $this->envoyerSansEchec($erreurs, fn () => $this->mailer->envoyerSuspensionHeritier($user, $demande, count($bloques), $compteDiffere));
            $this->notifierScenaristes($demande, $affectes, $userId, $erreurs);

            return $this->resultat($demande, ResultatTraitement::SUSPENDUE_HERITIER, sprintf('exécutée en partie, suspendue : héritier (%d personnage(s))', count($bloques)), $this->erreurs($erreurs));
        }

        $erreur = $this->terminer($demande, $rapport, $email, $beta, $now, $affectes, $userId);

        return $this->resultat($demande, ResultatTraitement::EXECUTEE, sprintf('exécutée (%d bloc(s))', count($effectifs)), $erreur);
    }

    /**
     * Repli après 7 jours sans réponse de l'héritier : personnage détaché et textes retirés, nom conservé.
     *
     * @param list<DonneesBloc> $blocs
     * @param list<int>         $bloques
     */
    // @mago-expect lint:excessive-parameter-list
    private function replier(DemandeDonnees $demande, User $user, array $blocs, array $bloques, DateTimeImmutable $now, bool $appliquer): ResultatTraitement
    {
        if (!$appliquer) {
            return $this->resultat($demande, ResultatTraitement::REPLI_HERITIER, sprintf('repli héritier (%d personnage(s))', count($bloques)));
        }

        $userId = (int) $user->getId();
        $email = $user->getEmail();
        $beta = $user->isUiBeta();
        $affectes = $this->personnagesAffectes($userId, [DonneesBloc::PERSONNAGES], [], PersonnageChoix::ANONYMISER, [], $bloques);

        $nouvelles = [];
        foreach ($bloques as $id) {
            $nouvelles[] = $this->anonymisation->repliHeritier($id);
        }
        if (in_array(DonneesBloc::COMPTE, $blocs, true)) {
            array_push($nouvelles, ...$this->anonymisation->executer($userId, [DonneesBloc::COMPTE], [], PersonnageChoix::CONSERVER, false, $now));
        }

        $rapport = $this->fusionner($demande->getRapport() ?? [], $nouvelles);
        $erreur = $this->terminer($demande, $rapport, $email, $beta, $now, $affectes, $userId);

        return $this->resultat($demande, ResultatTraitement::REPLI_HERITIER, sprintf('repli héritier appliqué (%d personnage(s)), demande terminée', count($bloques)), $erreur);
    }

    /**
     * Clôt la demande, envoie le rapport final et notifie les scénaristes. Les échecs d'envoi ne défont rien.
     *
     * @param list<array{bloc: string, statut: string, detail: string, raison: string}> $rapport
     * @param list<array{id: int, nom: string, scenaristes: list<int>, groupes: list<string>}> $affectes
     */
    // @mago-expect lint:excessive-parameter-list
    private function terminer(DemandeDonnees $demande, array $rapport, string $email, bool $beta, DateTimeImmutable $now, array $affectes = [], int $userId = 0): ?string
    {
        $partiel = false;
        foreach ($rapport as $ligne) {
            if (AnonymisationService::EN_ATTENTE === $ligne['statut'] && !in_array($ligne['bloc'], self::LIGNES_PERMANENTES, true)) {
                $partiel = true;
            }
        }

        $demande->setRapport($rapport);
        $demande->marquerExecutee($partiel, null, $now);
        $this->entityManager->flush();

        $erreurs = [];
        $this->envoyerSansEchec($erreurs, fn () => $this->mailer->envoyerRapportFinal($email, $beta, $demande, $rapport));
        $this->notifierScenaristes($demande, $affectes, $userId, $erreurs);

        return $this->erreurs($erreurs);
    }

    /**
     * Personnages dont le choix est bloqué par un héritier.
     *
     * @param list<DonneesBloc>           $blocs
     * @param array<int, PersonnageChoix> $choix
     *
     * @return list<int>
     */
    private function personnagesBloques(int $userId, array $blocs, array $choix, PersonnageChoix $defaut): array
    {
        if (!in_array(DonneesBloc::PERSONNAGES, $blocs, true)) {
            return [];
        }

        $avecHeritier = $this->anonymisation->personnagesAvecHeritier($userId);
        $bloques = [];
        foreach ($this->anonymisation->personnagesDuCompte($userId) as $id) {
            if (($choix[$id] ?? $defaut)->bloqueSiHeritier() && in_array($id, $avecHeritier, true)) {
                $bloques[] = $id;
            }
        }

        return $bloques;
    }

    /**
     * Personnages touchés par l'effacement (détachés, anonymisés ou textes retirés), lus AVANT l'anonymisation,
     * avec les scénaristes concernés (celui du personnage, celui de son groupe) et le nom du groupe.
     *
     * @param list<DonneesBloc>           $blocs
     * @param array<int, PersonnageChoix> $choix
     * @param list<int>                   $bloques exclus (en attente de l'héritier)
     * @param list<int>|null              $forces  personnages à retenir quel que soit le choix (repli)
     *
     * @return list<array{id: int, nom: string, scenaristes: list<int>, groupes: list<string>}>
     */
    // @mago-expect lint:excessive-parameter-list
    private function personnagesAffectes(int $userId, array $blocs, array $choix, PersonnageChoix $defaut, array $bloques, ?array $forces = null): array
    {
        if (!in_array(DonneesBloc::PERSONNAGES, $blocs, true)) {
            return [];
        }

        $ids = [];
        foreach ($this->anonymisation->personnagesDuCompte($userId) as $id) {
            if (in_array($id, $bloques, true)) {
                continue;
            }
            $retenu = null !== $forces ? in_array($id, $forces, true) : PersonnageChoix::CONSERVER !== ($choix[$id] ?? $defaut);
            if ($retenu) {
                $ids[] = $id;
            }
        }

        if ([] === $ids) {
            return [];
        }

        $connection = $this->entityManager->getConnection();
        $personnages = $connection->fetchAllAssociative('SELECT id, nom, scenariste_id FROM personnage WHERE id IN (:ids) ORDER BY id', ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]);
        $groupes = $connection->fetchAllAssociative(
            'SELECT DISTINCT p.personnage_id, g.nom, g.scenariste_id FROM participant p'
            . ' JOIN groupe_gn gg ON gg.id = p.groupe_gn_id JOIN `groupe` g ON g.id = gg.groupe_id'
            . ' WHERE p.user_id = :user AND p.personnage_id IN (:ids)',
            ['user' => $userId, 'ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );

        $affectes = [];
        foreach ($personnages as $ligne) {
            $scenaristes = null === $ligne['scenariste_id'] ? [] : [(int) $ligne['scenariste_id']];
            $noms = [];
            foreach ($groupes as $groupe) {
                if ((int) $groupe['personnage_id'] !== (int) $ligne['id']) {
                    continue;
                }
                $noms[] = (string) $groupe['nom'];
                if (null !== $groupe['scenariste_id']) {
                    $scenaristes[] = (int) $groupe['scenariste_id'];
                }
            }
            $affectes[] = [
                'id' => (int) $ligne['id'],
                'nom' => (string) $ligne['nom'],
                'scenaristes' => array_values(array_unique($scenaristes)),
                'groupes' => array_values(array_unique($noms)),
            ];
        }

        return $affectes;
    }

    /**
     * Une notification et un mail par scénariste concerné, dédoublonnés, sans le demandeur.
     *
     * @param list<array{id: int, nom: string, scenaristes: list<int>, groupes: list<string>}> $affectes
     * @param list<string> $erreurs
     */
    private function notifierScenaristes(DemandeDonnees $demande, array $affectes, int $userId, array &$erreurs): void
    {
        $parScenariste = [];
        foreach ($affectes as $personnage) {
            foreach ($personnage['scenaristes'] as $scenaristeId) {
                if ($scenaristeId === $userId) {
                    continue;
                }
                $parScenariste[$scenaristeId] ??= ['personnages' => [], 'groupes' => []];
                $parScenariste[$scenaristeId]['personnages'][] = sprintf('#%d %s', $personnage['id'], $personnage['nom']);
                array_push($parScenariste[$scenaristeId]['groupes'], ...$personnage['groupes']);
            }
        }

        $repository = $this->entityManager->getRepository(DemandeDonneesScenariste::class);
        foreach ($parScenariste as $scenaristeId => $infos) {
            $scenariste = $this->entityManager->find(User::class, $scenaristeId);
            if (!$scenariste instanceof User) {
                continue;
            }

            $personnages = array_values(array_unique($infos['personnages']));
            $groupes = array_values(array_unique($infos['groupes']));

            // Une seule notification et un seul mail par (demande, scénariste) : une demande traitée en deux temps
            // (héritier puis repli) ne renvoie que les personnages pas encore signalés.
            $suivi = $repository->findOneBy(['demande' => $demande, 'scenariste' => $scenariste]);
            if ($suivi instanceof DemandeDonneesScenariste) {
                $connus = DemandeDonneesMailer::personnagesDuResume($suivi->getResume());
                $personnages = array_values(array_diff($personnages, $connus));
                if ([] === $personnages) {
                    continue;
                }
                $suivi->completer(DemandeDonneesMailer::resumeScenariste([...$connus, ...$personnages], $groupes));
            } else {
                $suivi = new DemandeDonneesScenariste($demande, $scenariste, DemandeDonneesMailer::resumeScenariste($personnages, $groupes));
                $this->entityManager->persist($suivi);
            }

            $notification = new Notification();
            $notification->setText(DemandeDonneesMailer::texteScenariste($demande->getReference(), $personnages, $groupes));
            $notification->setUser($scenariste);
            $notification->setUrl($this->mailer->cheminNettoyage());
            $this->entityManager->persist($notification);
            $this->entityManager->flush();

            $this->envoyerSansEchec($erreurs, fn () => $this->mailer->envoyerNotificationScenariste($scenariste, $demande, $personnages, $groupes));
        }
    }

    /**
     * Rappel unique, par mail, aux scénaristes qui n'ont pas coché « nettoyage fait » 14 jours après la notification.
     * En simulation, ne fait que compter.
     *
     * @return array{rappels: int, erreurs: list<string>}
     */
    public function rappeler(DateTimeImmutable $now, bool $appliquer = false): array
    {
        $rappels = 0;
        $erreurs = [];

        foreach ($this->entityManager->getRepository(DemandeDonneesScenariste::class)->findARappeler($now) as $suivi) {
            $scenariste = $suivi->getScenariste();
            if (!$scenariste instanceof User) {
                continue;
            }

            ++$rappels;
            if (!$appliquer) {
                continue;
            }

            $suivi->marquerRappele($now);
            $this->entityManager->flush();
            $this->envoyerSansEchec($erreurs, fn () => $this->mailer->envoyerRappelScenariste($scenariste, $suivi));
        }

        return ['rappels' => $rappels, 'erreurs' => $erreurs];
    }

    /**
     * Fusionne un rapport précédent (partiel) avec les nouvelles lignes : les nouvelles lignes l'emportent,
     * les lignes « en attente » d'héritier et de clôture différée sont remplacées.
     *
     * @param list<array{bloc: string, statut: string, detail: string, raison: string}> $ancien
     * @param list<array{bloc: string, statut: string, detail: string, raison: string}> $nouveau
     *
     * @return list<array{bloc: string, statut: string, detail: string, raison: string}>
     */
    private function fusionner(array $ancien, array $nouveau): array
    {
        $nouveauxBlocs = array_column($nouveau, 'bloc');
        $conserves = array_filter($ancien, static function (array $ligne) use ($nouveauxBlocs): bool {
            if (in_array($ligne['bloc'], $nouveauxBlocs, true)) {
                return false;
            }
            $enAttente = AnonymisationService::EN_ATTENTE === $ligne['statut'];

            return !($enAttente && (str_starts_with($ligne['bloc'], DonneesBloc::PERSONNAGES->value . ' #') || DonneesBloc::COMPTE->value === $ligne['bloc']));
        });

        return array_values([...$conserves, ...$nouveau]);
    }

    /** @return list<DonneesBloc> */
    private function blocs(DemandeDonnees $demande): array
    {
        if (DemandeDonneesType::EFFACEMENT_TOTAL === $demande->getType()) {
            return DonneesBloc::cases();
        }

        $blocs = [];
        foreach ((array) ($demande->getPerimetre()['blocs'] ?? []) as $valeur) {
            $bloc = DonneesBloc::tryFrom((string) $valeur);
            if ($bloc instanceof DonneesBloc) {
                $blocs[] = $bloc;
            }
        }

        return $blocs;
    }

    /** @return array<int, PersonnageChoix> */
    private function choix(DemandeDonnees $demande): array
    {
        $choix = [];
        foreach ((array) ($demande->getPerimetre()['personnages'] ?? []) as $id => $valeur) {
            $choix[(int) $id] = PersonnageChoix::tryFrom((string) $valeur) ?? PersonnageChoix::CONSERVER;
        }

        return $choix;
    }

    private function choixParDefaut(DemandeDonnees $demande): PersonnageChoix
    {
        return PersonnageChoix::tryFrom((string) ($demande->getPerimetre()['personnage_par_defaut'] ?? '')) ?? PersonnageChoix::CONSERVER;
    }

    /**
     * @param list<string> $erreurs
     */
    private function envoyerSansEchec(array &$erreurs, callable $envoi): void
    {
        try {
            $envoi();
        } catch (\Throwable $e) {
            $this->logger->error('Envoi RGPD en échec', ['exception' => $e]);
            $erreurs[] = $e->getMessage();
        }
    }

    /** @param list<string> $erreurs */
    private function erreurs(array $erreurs): ?string
    {
        return [] === $erreurs ? null : 'Envoi en échec après traitement : ' . implode(' | ', $erreurs);
    }

    private function resultat(DemandeDonnees $demande, string $action, string $libelle, ?string $erreur = null): ResultatTraitement
    {
        return new ResultatTraitement($demande->getReference(), $demande->getType()->value, $demande->getStatut()->libelle(), $action, $libelle, $erreur);
    }
}
