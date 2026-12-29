<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DemandeDonnees;
use App\Entity\DemandeDonneesScenariste;
use App\Entity\ExportDonnees;
use App\Entity\LogAction;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use App\Enum\DonneesBloc;
use App\Enum\LogActionType;
use App\Enum\PersonnageChoix;
use App\Repository\DemandeDonneesRepository;
use App\Service\Rgpd\DemandeDonneesMailer;
use App\Service\Rgpd\DemandeDonneesService;
use App\Service\Rgpd\LienConfirmationService;
use App\Service\Rgpd\ResultatTraitement;
use App\Service\Rgpd\TraitementDemandesService;
use DateInterval;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Gestion et suivi des demandes de données personnelles (RGPD), menu Technique.
 *
 * Le registre ne contient ni e-mail ni nom civil : cette page n'en montre jamais, l'administrateur passe par la fiche
 * du compte. Chaque action est journalisée (LogAction) sans donnée sur la personne.
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:too-many-methods
// @mago-expect lint:kan-defect
#[IsGranted('ROLE_ADMIN')]
final class DemandesDonneesAdminController extends AbstractController
{
    /** Actions de traitement manuel affichées comme un succès. */
    private const array ACTIONS_REUSSIES = [
        ResultatTraitement::EXECUTEE,
        ResultatTraitement::REPLI_HERITIER,
        ResultatTraitement::SUSPENDUE_HERITIER,
        ResultatTraitement::SUSPENDUE_PARTICIPATION,
    ];

    private const int PAR_PAGE = 25;
    private const int MOTIF_MAX = 2000;

    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private readonly DemandeDonneesRepository $repository,
        private readonly TraitementDemandesService $traitement,
        private readonly DemandeDonneesMailer $mailer,
        private readonly EntityManagerInterface $entityManager,
        private readonly LienConfirmationService $lienConfirmation,
        private readonly DemandeDonneesService $demandes,
    ) {
    }

    #[Route('/admin/donnees-personnelles', name: 'admin.donnees.list', methods: ['GET', 'POST'])]
    public function listAction(Request $request): Response
    {
        $now = new DateTimeImmutable();

        // Recherche par adresse e-mail (de connexion, de contact, ou celle de la demande) : en POST pour que l'adresse
        // ne figure ni dans l'URL ni dans les journaux, et elle n'est jamais réaffichée.
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('admin_donnees_recherche', $request->request->getString('_token'))) {
                throw new AccessDeniedHttpException('Jeton CSRF invalide.');
            }
            $email = trim($request->request->getString('email'));
            if (false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->addFlash('error', 'Saisissez une adresse e-mail complète (recherche exacte).');

                return $this->redirectToRoute('admin.donnees.list');
            }

            return $this->render('admin/donnees/liste.twig', [
                'paginator' => $this->repository->rechercherParEmail($email, $this->demandes->pseudonymiser($email)),
                'compteurs' => $this->repository->compter($now),
                'filtre' => 'toutes',
                'tri' => 'asc',
                'filtres' => $this->filtres(),
                'now' => $now,
                'recherche' => true,
            ]);
        }

        $filtre = $request->query->getString('filtre', 'ouvertes');
        if (!in_array($filtre, DemandeDonneesRepository::FILTRES, true) && !DemandeDonneesStatut::tryFrom($filtre) instanceof DemandeDonneesStatut) {
            $filtre = 'ouvertes';
        }
        $desc = 'desc' === $request->query->getString('tri');

        return $this->render('admin/donnees/liste.twig', [
            'paginator' => $this->repository->rechercher($filtre, $now, $request->query->getInt('page', 1), self::PAR_PAGE, $desc),
            'compteurs' => $this->repository->compter($now),
            'filtre' => $filtre,
            'tri' => $desc ? 'desc' : 'asc',
            'filtres' => $this->filtres(),
            'now' => $now,
        ]);
    }

    #[Route('/admin/donnees-personnelles/{demande}', name: 'admin.donnees.view', requirements: ['demande' => Requirement::DIGITS], methods: ['GET'])]
    public function viewAction(#[MapEntity] DemandeDonnees $demande): Response
    {
        $perimetre = $demande->getPerimetre();
        $blocs = [];
        foreach ((array) ($perimetre['blocs'] ?? []) as $valeur) {
            $blocs[] = DonneesBloc::tryFrom((string) $valeur)?->libelle() ?? (string) $valeur;
        }
        $choix = [];
        foreach ((array) ($perimetre['personnages'] ?? []) as $id => $valeur) {
            $choix[(int) $id] = PersonnageChoix::tryFrom((string) $valeur)?->libelle() ?? (string) $valeur;
        }

        $now = new DateTimeImmutable();
        $exports = [];
        foreach ($this->entityManager->getRepository(ExportDonnees::class)->findBy(['demande' => $demande], ['id' => 'ASC']) as $export) {
            // Jamais le jeton : seule l'empreinte existe en base, et elle n'est pas montrée.
            $exports[] = ['export' => $export, 'valide' => $export->estValide($now)];
        }

        return $this->render('admin/donnees/detail.twig', [
            'demande' => $demande,
            'blocs' => $blocs,
            'choix' => $choix,
            'defaut' => PersonnageChoix::tryFrom((string) ($perimetre['personnage_par_defaut'] ?? ''))?->libelle(),
            'exportAvant' => true === ($perimetre['export_avant'] ?? false),
            'exportJours' => $perimetre['export_jours'] ?? null,
            'blocage' => $perimetre['blocage'] ?? null,
            'exports' => $exports,
            'scenaristes' => $this->entityManager->getRepository(DemandeDonneesScenariste::class)->findPourDemande($demande),
            'rapport' => $demande->getRapport(),
            'enRetard' => !$demande->getStatut()->estTerminee() && $demande->getEcheanceLe() < $now,
            'peutRelancer' => $this->peutRelancer($demande),
            'peutValiderSansReponse' => $demande->peutEtreValideeSansReponse($now),
            'peutTraiter' => in_array($demande->getStatut(), [DemandeDonneesStatut::CONFIRMEE, DemandeDonneesStatut::SUSPENDUE], true),
            'peutRenvoyer' => DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION === $demande->getStatut() && $demande->getUser() instanceof User,
            'situation' => $this->situation($demande, $exports, $now),
            'now' => $now,
        ]);
    }

    #[Route('/admin/donnees-personnelles/{demande}/refuser', name: 'admin.donnees.refuser', requirements: ['demande' => Requirement::DIGITS], methods: ['POST'])]
    public function refuserAction(#[MapEntity] DemandeDonnees $demande, Request $request): RedirectResponse
    {
        $this->verifierCsrf($demande, $request);

        $motif = mb_substr(trim($request->request->getString('motif')), 0, self::MOTIF_MAX);
        if ('' === $motif) {
            $this->addFlash('error', 'Le motif du refus est obligatoire.');

            return $this->versDetail($demande);
        }
        if ($demande->getStatut()->estTerminee()) {
            $this->addFlash('error', sprintf('La demande %s est déjà terminée.', $demande->getReference()));

            return $this->versDetail($demande);
        }

        $admin = $this->getUser();
        $demande->refuser($motif, $admin instanceof User ? $admin : null);
        $this->entityManager->flush();
        $this->journaliser($demande, 'refus', $motif);

        $personne = $demande->getUser();
        if ($personne instanceof User) {
            try {
                $this->mailer->envoyerRefus($personne, $demande);
                $this->addFlash('success', sprintf('Demande %s refusée, la personne a été prévenue par mail.', $demande->getReference()));
            } catch (\Throwable) {
                $this->addFlash('warning', sprintf('Demande %s refusée, mais le mail n\'a pas pu être envoyé : prévenez la personne à la main.', $demande->getReference()));
            }
        } else {
            $this->addFlash('success', sprintf('Demande %s refusée (compte anonymisé, aucun mail envoyé).', $demande->getReference()));
        }

        return $this->versDetail($demande);
    }

    #[Route('/admin/donnees-personnelles/{demande}/relancer', name: 'admin.donnees.relancer', requirements: ['demande' => Requirement::DIGITS], methods: ['POST'])]
    public function relancerAction(#[MapEntity] DemandeDonnees $demande, Request $request): RedirectResponse
    {
        $this->verifierCsrf($demande, $request);

        if (!$this->peutRelancer($demande)) {
            $this->addFlash('error', 'Seule une demande suspendue pour une participation à venir peut être relancée à la main (un blocage par héritier se replie tout seul à l\'échéance).');

            return $this->versDetail($demande);
        }

        $now = new DateTimeImmutable();
        $demande->relancerMaintenant($now);
        $this->entityManager->flush();
        $this->journaliser($demande, 'relance');
        $this->traiterEtAfficher($demande, $now);

        return $this->versDetail($demande);
    }

    #[Route('/admin/donnees-personnelles/{demande}/traiter', name: 'admin.donnees.traiter', requirements: ['demande' => Requirement::DIGITS], methods: ['POST'])]
    public function traiterAction(#[MapEntity] DemandeDonnees $demande, Request $request): RedirectResponse
    {
        $this->verifierCsrf($demande, $request);

        $this->journaliser($demande, 'traitement');
        $this->traiterEtAfficher($demande, new DateTimeImmutable());

        return $this->versDetail($demande);
    }

    /**
     * Lance un effacement resté sans réponse au-delà du délai. Rien n'est effacé ici : la demande passe en
     * « confirmée » et suit le circuit habituel (rétractation de 24 h, export, héritier, participation).
     */
    #[Route('/admin/donnees-personnelles/{demande}/lancer-sans-reponse', name: 'admin.donnees.sans_reponse', requirements: ['demande' => Requirement::DIGITS], methods: ['POST'])]
    public function lancerSansReponseAction(#[MapEntity] DemandeDonnees $demande, Request $request): RedirectResponse
    {
        $this->verifierCsrf($demande, $request);

        $now = new DateTimeImmutable();
        $personne = $demande->getUser();
        if (!$personne instanceof User || !$demande->peutEtreValideeSansReponse($now)) {
            $this->addFlash('error', sprintf('La demande %s ne peut pas être lancée : seul un effacement resté sans réponse au-delà de 48 h le peut.', $demande->getReference()));

            return $this->versDetail($demande);
        }

        // La personne est prévenue d'abord : sans ce mail, elle ne pourrait pas annuler à temps.
        try {
            $this->mailer->envoyerLancementSansReponse($personne, $demande, $now->add(new DateInterval(DemandeDonnees::DELAI_RETRACTATION)));
        } catch (\Throwable) {
            $this->addFlash('error', sprintf('Le mail d\'information de %s n\'a pas pu être envoyé : l\'effacement n\'est pas lancé, réessayez plus tard.', $demande->getReference()));

            return $this->versDetail($demande);
        }

        $demande->validerSansReponse($now);
        $this->entityManager->flush();
        $this->journaliser($demande, 'lancement_sans_reponse');
        $this->addFlash('success', sprintf('Effacement %s lancé faute de réponse : la personne est prévenue et peut annuler pendant 24 h.', $demande->getReference()));

        return $this->versDetail($demande);
    }

    /** Renvoie le lien de confirmation à la personne : l'administration ne confirme jamais à sa place. */
    #[Route('/admin/donnees-personnelles/{demande}/renvoyer-confirmation', name: 'admin.donnees.renvoyer', requirements: ['demande' => Requirement::DIGITS], methods: ['POST'])]
    public function renvoyerConfirmationAction(#[MapEntity] DemandeDonnees $demande, Request $request): RedirectResponse
    {
        $this->verifierCsrf($demande, $request);

        if (DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION !== $demande->getStatut() || !$demande->getUser() instanceof User) {
            $this->addFlash('error', sprintf('La demande %s n\'attend pas de confirmation : rien à renvoyer.', $demande->getReference()));

            return $this->versDetail($demande);
        }

        try {
            $expire = $this->lienConfirmation->envoyer($demande);
            $this->addFlash('success', sprintf(
                'Mail de confirmation de %s renvoyé à l\'adresse de connexion du compte (lien valable jusqu\'au %s). La personne doit l\'ouvrir en étant connectée avec son compte.',
                $demande->getReference(),
                $expire->format('d/m/Y H:i'),
            ));
        } catch (\Throwable) {
            $this->addFlash('error', sprintf('Le mail de confirmation de %s n\'a pas pu être envoyé : réessayez plus tard.', $demande->getReference()));
        }
        $this->journaliser($demande, 'renvoi_confirmation');

        return $this->versDetail($demande);
    }

    /**
     * Pourquoi la demande en est là, qui doit agir et à partir de quand : affiché en tête des actions,
     * notamment quand aucun bouton ne peut faire avancer la demande.
     *
     * @param list<array{export: ExportDonnees, valide: bool}> $exports
     *
     * @return array{texte: string, qui: string, date: ?\DateTimeInterface}|null
     */
    private function situation(DemandeDonnees $demande, array $exports, DateTimeImmutable $now): ?array
    {
        $statut = $demande->getStatut();
        if ($statut->estTerminee()) {
            return null;
        }

        if (!$demande->getUser() instanceof User) {
            return ['texte' => 'Le compte n\'existe plus (anonymisé) : il n\'y a plus rien à exécuter. Refusez la demande avec un motif pour la clore.', 'qui' => 'Administration', 'date' => null];
        }

        $exportAvant = true === ($demande->getPerimetre()['export_avant'] ?? false);
        $blocage = $demande->getPerimetre()['blocage'] ?? null;

        return match (true) {
            DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION === $statut && $demande->peutEtreValideeSansReponse($now) => [
                'texte' => 'Sans réponse au mail de confirmation depuis la date indiquée. Vous pouvez renvoyer le lien, ou lancer l\'effacement : il sera exécutable 24 h plus tard et la personne pourra encore l\'annuler.',
                'qui' => 'Administration ou personne concernée',
                'date' => $demande->getFinDelaiConfirmation(),
            ],
            DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION === $statut => [
                'texte' => 'La personne n\'a pas encore confirmé sa demande avec le lien reçu par e-mail (valable 48 h, connexion avec son compte obligatoire). Rien ne peut être exécuté avant, et l\'administration ne peut pas confirmer à sa place. Si le lien a expiré ou n\'est pas arrivé, renvoyez-le ; la personne peut aussi le faire depuis « Mes données ». Seule exception : un effacement resté sans réponse, que l\'administration pourra lancer 48 h après le dernier envoi du mail : si ce délai est dépassé et qu\'aucun bouton de lancement n\'apparaît, aucun envoi n\'est enregistré, renvoyez d\'abord le mail.',
                'qui' => 'La personne concernée',
                'date' => $demande->getDemandeeLe(),
            ],
            DemandeDonneesStatut::EN_COURS_VALIDATION === $statut => [
                'texte' => 'Statut « en cours de validation » : aucun traitement automatique ni manuel ne reprend une demande dans ce statut. Refusez-la avec un motif, ou corrigez son statut en base après analyse.',
                'qui' => 'Administration',
                'date' => null,
            ],
            DemandeDonneesStatut::SUSPENDUE === $statut && 'heritier' === $blocage => [
                'texte' => 'Suspendue : des personnages sont bloqués par un héritier. Sans réponse, le repli (personnage détaché, textes retirés) est appliqué automatiquement à la date indiquée.',
                'qui' => 'Traitement quotidien (ou le joueur de l\'héritier)',
                'date' => $demande->getRelanceLe(),
            ],
            DemandeDonneesStatut::SUSPENDUE === $statut => [
                'texte' => 'Suspendue : participation à un GN à venir. La demande est réexaminée à la date de relance ; une fois la participation annulée ou le GN passé, « Relancer maintenant » la reprend.',
                'qui' => 'Gestion des inscriptions, puis traitement quotidien',
                'date' => $demande->getRelanceLe(),
            ],
            DemandeDonneesType::EXPORT === $demande->getType() => [
                'texte' => 'Export confirmé mais jamais généré (échec lors de la confirmation). « Traiter maintenant » le génère et envoie le lien à la personne.',
                'qui' => 'Administration',
                'date' => null,
            ],
            DemandeDonneesType::DESACTIVATION === $demande->getType() => [
                'texte' => 'Confirmée : le compte sera désactivé au prochain traitement quotidien, ou tout de suite avec « Traiter maintenant ».',
                'qui' => 'Traitement quotidien',
                'date' => $demande->getConfirmeeLe(),
            ],
            !$demande->peutEtreExecutee($now) => [
                'texte' =>
                    ($demande->estValideeSansReponse() ? 'Lancée par l\'administration faute de réponse' : 'Confirmée')
                        . ' : délai de rétractation de 24 h en cours, la personne peut encore annuler. Exécution possible à partir de la date indiquée.',
                'qui' => 'Traitement quotidien',
                'date' => $demande->getExecutableApres(),
            ],
            $exportAvant && [] === $exports => [
                'texte' => 'Export préalable demandé mais jamais généré (échec lors de la confirmation). « Traiter maintenant » le génère et l\'envoie à la personne ; l\'effacement attendra ensuite son téléchargement.',
                'qui' => 'Administration',
                'date' => null,
            ],
            $exportAvant && !$this->exportLibere($exports) => [
                'texte' => 'Confirmée : l\'effacement attend que la personne télécharge son export préalable, ou que le lien expire ou soit révoqué (date indiquée).',
                'qui' => 'La personne concernée',
                'date' => $this->expirationExport($exports),
            ],
            default => [
                'texte' => 'Confirmée et exécutable : le prochain traitement quotidien l\'exécutera (sauf participation à un GN à venir), ou tout de suite avec « Traiter maintenant ».',
                'qui' => 'Traitement quotidien',
                'date' => $demande->getExecutableApres(),
            ],
        };
    }

    /** @param list<array{export: ExportDonnees, valide: bool}> $exports */
    private function exportLibere(array $exports): bool
    {
        foreach ($exports as $ligne) {
            if ($ligne['export']->getTelechargements() > 0 || !$ligne['valide']) {
                return true;
            }
        }

        return false;
    }

    /** @param list<array{export: ExportDonnees, valide: bool}> $exports */
    private function expirationExport(array $exports): ?\DateTimeInterface
    {
        $dates = array_map(static fn (array $ligne): \DateTimeInterface => $ligne['export']->getExpireLe(), $exports);

        return [] === $dates ? null : min($dates);
    }

    private function peutRelancer(DemandeDonnees $demande): bool
    {
        return DemandeDonneesStatut::SUSPENDUE === $demande->getStatut() && 'heritier' !== ($demande->getPerimetre()['blocage'] ?? null);
    }

    /** Traite cette seule demande, hors commande quotidienne, et affiche le résultat en message. */
    private function traiterEtAfficher(DemandeDonnees $demande, DateTimeImmutable $now): void
    {
        try {
            $resultat = $this->traitement->traiterUne($demande, $now, true);
        } catch (\Throwable $exception) {
            $this->addFlash('error', sprintf('Traitement de %s en échec : %s', $demande->getReference(), $exception->getMessage()));

            return;
        }

        $message = sprintf('%s : %s.', $resultat->reference, $resultat->libelle);
        if (null !== $resultat->erreur) {
            $this->addFlash('error', $message . ' ' . $resultat->erreur);
        } elseif (in_array($resultat->action, self::ACTIONS_REUSSIES, true)) {
            $this->addFlash('success', $message);
        } else {
            $this->addFlash('info', $message);
        }
    }

    private function verifierCsrf(DemandeDonnees $demande, Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::csrfId($demande), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Jeton CSRF invalide.');
        }
    }

    public static function csrfId(DemandeDonnees $demande): string
    {
        return 'admin_donnees_' . $demande->getId();
    }

    private function versDetail(DemandeDonnees $demande): RedirectResponse
    {
        return $this->redirectToRoute('admin.donnees.view', ['demande' => $demande->getId()]);
    }

    private function journaliser(DemandeDonnees $demande, string $action, ?string $motif = null): void
    {
        $admin = $this->getUser();
        $log = new LogAction();
        $log->setDate(new DateTime());
        $log->setType(LogActionType::DEMANDE_DONNEES);
        $log->setUser($admin instanceof User ? $admin : null);
        $log->setData(['demande' => $demande->getReference(), 'action' => $action] + (null === $motif ? [] : ['motif' => $motif]));
        $this->entityManager->persist($log);
        $this->entityManager->flush();
    }

    /** @return array<string, string> */
    private function filtres(): array
    {
        return [
            'ouvertes' => 'Ouvertes',
            'a_relancer' => 'Suspendues à relancer',
            'en_retard' => 'En retard',
            'validation' => 'En attente de validation',
            DemandeDonneesStatut::SUSPENDUE->value => 'Suspendues',
            DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION->value => 'En attente de confirmation',
            'terminees' => 'Terminées',
            'toutes' => 'Toutes',
        ];
    }
}
