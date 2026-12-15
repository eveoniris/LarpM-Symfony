<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use App\Entity\DemandeDonnees;
use App\Entity\ExportDonnees;
use App\Entity\User;
use DateTimeImmutable;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Mails du parcours « Mes données » : confirmation de la demande et export prêt.
 *
 * Envoi immédiat (comme les mails de confirmation de compte) : la personne attend le message
 * pour continuer. Aucune donnée personnelle dans le sujet.
 */
final readonly class DemandeDonneesMailer
{
    public const string CONTACT = 'gestion@eveoniris.com';

    public function __construct(
        private Environment $twig,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $router,
    ) {
    }

    /** Lien signé de confirmation, valable jusqu'à $expireLe. */
    public function envoyerConfirmation(User $user, DemandeDonnees $demande, string $urlSignee, DateTimeImmutable $expireLe): void
    {
        $this->envoyer($user, 'user/email/rgpd_confirmation.twig', [
            'reference' => $demande->getReference(),
            'type' => $demande->getType(),
            'urlConfirmation' => $urlSignee,
            'expireLe' => $expireLe,
            'efface' => $demande->getType()->efface(),
            'contact' => self::CONTACT,
        ]);
    }

    /** Lien de téléchargement ; le jeton clair n'existe qu'à ce moment-là. */
    public function envoyerExportPret(User $user, DemandeDonnees $demande, ExportDonnees $export, string $jeton): void
    {
        $this->envoyer($user, 'user/email/rgpd_export_pret.twig', [
            'reference' => $demande->getReference(),
            'urlTelechargement' => $this->router->generate('mes_donnees.export', ['jeton' => $jeton], UrlGeneratorInterface::ABSOLUTE_URL),
            'urlPage' => $this->router->generate('mes_donnees.index', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'expireLe' => $export->getExpireLe(),
            'contact' => self::CONTACT,
        ]);
    }

    /** @param array<string, mixed> $contexte */
    private function envoyer(User $user, string $template, array $contexte): void
    {
        $contexte['uiBeta'] = $user->isUiBeta();
        $gabarit = $this->twig->load($template);

        $email = (new TemplatedEmail())
            ->subject(trim($gabarit->renderBlock('subject', $contexte)))
            ->text($gabarit->renderBlock('body_text', $contexte))
            ->htmlTemplate($template)
            ->context($contexte)
            ->to($user->getEmail())
            ->replyTo(new Address(self::CONTACT));

        $this->mailer->send($email);
    }
}
