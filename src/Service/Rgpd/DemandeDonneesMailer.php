<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use App\Entity\DemandeDonnees;
use App\Entity\DemandeDonneesScenariste;
use App\Entity\ExportDonnees;
use App\Entity\User;
use App\Enum\DonneesBloc;
use DateTimeImmutable;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Mails du parcours « Mes données » : confirmation, export prêt, suspension, rapport final, scénaristes.
 *
 * Envoi immédiat (comme les mails de confirmation de compte) : la personne attend le message
 * pour continuer. Aucune donnée personnelle dans le sujet.
 */
// @mago-expect lint:too-many-methods
final readonly class DemandeDonneesMailer
{
    public const string CONTACT = 'gestion@eveoniris.com';

    private const array STATUTS = [
        AnonymisationService::SUPPRIME => 'Supprimé',
        AnonymisationService::ANONYMISE => 'Anonymisé',
        AnonymisationService::CONSERVE => 'Conservé',
        AnonymisationService::EN_ATTENTE => 'En attente',
        AnonymisationService::DESACTIVE => 'Désactivé',
        'exporte' => 'Exporté',
    ];

    private const array BLOCS_TECHNIQUES = [
        'demande' => 'Demande',
        'fichiers_identite' => 'Photo d\'identité sur disque',
        'discord_roles' => 'Rôles Discord',
        'logs_securite' => 'Journaux de sécurité',
        'export' => 'Export',
    ];

    public function __construct(
        private Environment $twig,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $router,
    ) {
    }

    /** Lien signé de confirmation, valable jusqu'à $expireLe. */
    public function envoyerConfirmation(User $user, DemandeDonnees $demande, string $urlSignee, DateTimeImmutable $expireLe): void
    {
        $this->envoyer($user->getEmail(), $user->isUiBeta(), 'user/email/rgpd_confirmation.twig', [
            'reference' => $demande->getReference(),
            'type' => $demande->getType(),
            'urlConfirmation' => $urlSignee,
            'expireLe' => $expireLe,
            'efface' => $demande->getType()->efface(),
            'contact' => self::CONTACT,
        ]);
    }

    /** Lien de téléchargement ; le jeton clair n'existe qu'à ce moment-là. */
    public function envoyerExportPret(User $user, DemandeDonnees $demande, ExportDonnees $export, string $jeton, bool $avantEffacement = false): void
    {
        $this->envoyer($user->getEmail(), $user->isUiBeta(), 'user/email/rgpd_export_pret.twig', [
            'reference' => $demande->getReference(),
            'urlTelechargement' => $this->router->generate('mes_donnees.export', ['jeton' => $jeton], UrlGeneratorInterface::ABSOLUTE_URL),
            'urlPage' => $this->urlPage(),
            'expireLe' => $export->getExpireLe(),
            'avantEffacement' => $avantEffacement,
            'contact' => self::CONTACT,
        ]);
    }

    /** Demande suspendue (ou relancée) à cause d'une participation à un GN à venir : à la personne. */
    public function envoyerSuspensionParticipation(User $user, DemandeDonnees $demande, bool $relance = false): void
    {
        $this->envoyer($user->getEmail(), $user->isUiBeta(), 'user/email/rgpd_suspension_participation.twig', [
            'reference' => $demande->getReference(),
            'type' => $demande->getType(),
            'relance' => $relance,
            'relanceLe' => $demande->getRelanceLe(),
            'urlPage' => $this->urlPage(),
            'contact' => self::CONTACT,
        ]);
    }

    /** Alerte à la gestion : numéro de demande et nombre de participations, aucune autre donnée personnelle. */
    public function envoyerAlerteGestion(DemandeDonnees $demande, int $participations, bool $relance = false): void
    {
        $this->envoyer(self::CONTACT, false, 'user/email/rgpd_alerte_gestion.twig', [
            'reference' => $demande->getReference(),
            'type' => $demande->getType(),
            'participations' => $participations,
            'relance' => $relance,
            'relanceLe' => $demande->getRelanceLe(),
            'contact' => self::CONTACT,
        ]);
    }

    /** Des personnages sont bloqués par un héritier : le reste est traité, la demande attend. */
    public function envoyerSuspensionHeritier(User $user, DemandeDonnees $demande, int $nombre, bool $compteDiffere): void
    {
        $this->envoyer($user->getEmail(), $user->isUiBeta(), 'user/email/rgpd_suspension_heritier.twig', [
            'reference' => $demande->getReference(),
            'type' => $demande->getType(),
            'nombre' => $nombre,
            'compteDiffere' => $compteDiffere,
            'relanceLe' => $demande->getRelanceLe(),
            'urlPage' => $this->urlPage(),
            'contact' => self::CONTACT,
        ]);
    }

    /**
     * Rapport final, envoyé à l'adresse que le compte avait avant l'exécution (le bloc compte la remplace).
     *
     * @param list<array{bloc: string, statut: string, detail: string, raison: string}> $rapport
     */
    public function envoyerRapportFinal(string $email, bool $uiBeta, DemandeDonnees $demande, array $rapport): void
    {
        $this->envoyer($email, $uiBeta, 'user/email/rgpd_rapport_final.twig', [
            'reference' => $demande->getReference(),
            'type' => $demande->getType(),
            'efface' => $demande->getType()->efface(),
            'lignes' => array_map($this->lisible(...), $rapport),
            'contact' => self::CONTACT,
        ]);
    }

    /**
     * Notification d'un scénariste concerné : numéro de demande, personnages et groupes, aucune donnée sur la personne.
     *
     * @param list<string> $personnages libellés « #id nom »
     * @param list<string> $groupes
     */
    public function envoyerNotificationScenariste(User $scenariste, DemandeDonnees $demande, array $personnages, array $groupes): void
    {
        $this->envoyer($scenariste->getEmail(), $scenariste->isUiBeta(), 'user/email/rgpd_notification_scenariste.twig', [
            'reference' => $demande->getReference(),
            'texte' => self::texteScenariste($demande->getReference(), $personnages, $groupes),
            'urlNettoyage' => $this->router->generate('scenariste.nettoyage', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'contact' => self::CONTACT,
        ]);
    }

    /** Rappel unique envoyé au scénariste qui n'a pas coché « nettoyage fait » après 14 jours. */
    public function envoyerRappelScenariste(User $scenariste, DemandeDonneesScenariste $suivi): void
    {
        $this->envoyer($scenariste->getEmail(), $scenariste->isUiBeta(), 'user/email/rgpd_rappel_scenariste.twig', [
            'reference' => $suivi->getDemande()->getReference(),
            'resume' => $suivi->getResume(),
            'notifieLe' => $suivi->getNotifieLe(),
            'urlNettoyage' => $this->router->generate('scenariste.nettoyage', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'contact' => self::CONTACT,
        ]);
    }

    /** L'administration lance l'effacement faute de réponse : la personne doit pouvoir l'annuler. */
    public function envoyerLancementSansReponse(User $user, DemandeDonnees $demande, DateTimeImmutable $executableApres): void
    {
        $this->envoyer($user->getEmail(), $user->isUiBeta(), 'user/email/rgpd_lancement_sans_reponse.twig', [
            'reference' => $demande->getReference(),
            'type' => $demande->getType(),
            'executableApres' => $executableApres,
            'urlPage' => $this->urlPage(),
            'contact' => self::CONTACT,
        ]);
    }

    /** Refus de la demande par la gestion : le motif est rédigé par l'administrateur, jamais dans le sujet. */
    public function envoyerRefus(User $user, DemandeDonnees $demande): void
    {
        $this->envoyer($user->getEmail(), $user->isUiBeta(), 'user/email/rgpd_refus.twig', [
            'reference' => $demande->getReference(),
            'type' => $demande->getType(),
            'motif' => $demande->getMotifRefus(),
            'urlPage' => $this->urlPage(),
            'contact' => self::CONTACT,
        ]);
    }

    /**
     * Alerte avant anonymisation d'un compte inactif. L'échec de l'envoi remonte à l'appelant : sans alerte
     * réussie, le compte n'est jamais anonymisé.
     */
    public function envoyerAlerteInactivite(User $user, string $adresse, DateTimeImmutable $echeance, bool $joueur, bool $desactive): void
    {
        $this->envoyer($adresse, $user->isUiBeta(), 'user/email/rgpd_alerte_inactivite.twig', [
            'echeance' => $echeance,
            'joueur' => $joueur,
            'desactive' => $desactive,
            'urlConnexion' => $this->router->generate('app_login', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'urlPage' => $this->urlPage(),
            'contact' => self::CONTACT,
        ]);
    }

    /** Accusé après confirmation par la personne : ce qui va se passer, à partir de quand, comment annuler. */
    public function envoyerAccuseConfirmation(User $user, DemandeDonnees $demande): void
    {
        $this->envoyer($user->getEmail(), $user->isUiBeta(), 'user/email/rgpd_accuse_confirmation.twig', [
            'reference' => $demande->getReference(),
            'type' => $demande->getType(),
            'efface' => $demande->getType()->efface(),
            'confirmeeLe' => $demande->getConfirmeeLe(),
            'executableApres' => $demande->getExecutableApres(),
            'exportAvant' => true === ($demande->getPerimetre()['export_avant'] ?? false),
            'echeanceLe' => $demande->getEcheanceLe(),
            'urlPage' => $this->urlPage(),
            'contact' => self::CONTACT,
        ]);
    }

    /** La personne a annulé sa demande depuis la page « Mes données ». */
    public function envoyerAnnulation(User $user, DemandeDonnees $demande): void
    {
        $this->envoyer($user->getEmail(), $user->isUiBeta(), 'user/email/rgpd_annulation.twig', [
            'reference' => $demande->getReference(),
            'type' => $demande->getType(),
            'urlPage' => $this->urlPage(),
            'contact' => self::CONTACT,
        ]);
    }

    /** Chemin (sans domaine) de la page de suivi du nettoyage, pour les notifications internes. */
    public function cheminNettoyage(): string
    {
        return $this->router->generate('scenariste.nettoyage');
    }

    /**
     * Résumé conservé pour le suivi : « personnage(s) : #id nom, ... ; groupe(s) : nom, ... ».
     *
     * @param list<string> $personnages libellés « #id nom »
     * @param list<string> $groupes
     */
    public static function resumeScenariste(array $personnages, array $groupes): string
    {
        return sprintf(
            'personnage(s) : %s ; groupe(s) : %s',
            [] === $personnages ? 'aucun' : implode(', ', $personnages),
            [] === $groupes ? 'aucun' : implode(', ', array_values(array_unique($groupes))),
        );
    }

    /**
     * Libellés de personnages d'un résumé produit par resumeScenariste().
     *
     * @return list<string>
     */
    public static function personnagesDuResume(string $resume): array
    {
        $debut = 'personnage(s) : ';
        $partie = explode(' ; groupe(s) : ', $resume)[0];
        if (!str_starts_with($partie, $debut)) {
            return [];
        }

        $liste = substr($partie, strlen($debut));

        return 'aucun' === $liste ? [] : explode(', ', $liste);
    }

    /**
     * Texte commun à la notification interne et au mail des scénaristes.
     *
     * @param list<string> $personnages libellés « #id nom »
     * @param list<string> $groupes
     */
    public static function texteScenariste(string $reference, array $personnages, array $groupes): string
    {
        return sprintf(
            'Une personne a demandé la suppression de ses données (demande %s, personnage(s) : %s, groupe : %s). Merci de nettoyer toute information la concernant sur vos drives et votre poste local, et de voir avec elle s\'il faut aussi purger les emails d\'échange.',
            $reference,
            [] === $personnages ? 'aucun' : implode(', ', $personnages),
            [] === $groupes ? 'aucun' : implode(', ', $groupes),
        );
    }

    /**
     * @param array{bloc: string, statut: string, detail: string, raison: string} $ligne
     *
     * @return array{bloc: string, statut: string, detail: string, raison: string}
     */
    private function lisible(array $ligne): array
    {
        $bloc = $ligne['bloc'];
        if (str_starts_with($bloc, DonneesBloc::PERSONNAGES->value . ' #')) {
            $bloc = 'Personnage #' . substr($bloc, strlen(DonneesBloc::PERSONNAGES->value . ' #'));
        } else {
            $bloc = DonneesBloc::tryFrom($bloc)?->libelle() ?? self::BLOCS_TECHNIQUES[$bloc] ?? $bloc;
        }

        return ['bloc' => $bloc, 'statut' => self::STATUTS[$ligne['statut']] ?? $ligne['statut'], 'detail' => $ligne['detail'], 'raison' => $ligne['raison']];
    }

    private function urlPage(): string
    {
        return $this->router->generate('mes_donnees.index', [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** @param array<string, mixed> $contexte */
    private function envoyer(string $destinataire, bool $uiBeta, string $template, array $contexte): void
    {
        $contexte['uiBeta'] = $uiBeta;
        $gabarit = $this->twig->load($template);

        $email = (new TemplatedEmail())
            ->subject(trim($gabarit->renderBlock('subject', $contexte)))
            ->text($gabarit->renderBlock('body_text', $contexte))
            ->htmlTemplate($template)
            ->context($contexte)
            ->to($destinataire)
            ->replyTo(new Address(self::CONTACT));

        $this->mailer->send($email);
    }
}
