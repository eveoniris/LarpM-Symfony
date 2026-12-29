<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use App\Entity\DemandeDonnees;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Lien signé de confirmation d'une demande de données, envoyé à la personne concernée.
 *
 * Seule la personne confirme sa demande : le lien part toujours à l'adresse de connexion du compte, y compris
 * quand l'administration demande un renvoi, et il exige d'être connecté avec ce compte. Sans réponse au-delà de
 * sa validité, l'administration peut lancer un effacement (DemandeDonnees::validerSansReponse).
 */
final readonly class LienConfirmationService
{
    /** Validité du lien de confirmation envoyé par mail. */
    public const string VALIDITE = DemandeDonnees::DELAI_CONFIRMATION;

    public function __construct(
        private UriSigner $uriSigner,
        private UrlGeneratorInterface $router,
        private DemandeDonneesMailer $mailer,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Génère un nouveau lien (valable 48 h) et l'envoie ; l'échec d'envoi remonte à l'appelant.
     *
     * @return DateTimeImmutable fin de validité du lien
     */
    public function envoyer(DemandeDonnees $demande, ?DateTimeImmutable $now = null): DateTimeImmutable
    {
        $user = $demande->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La demande n\'est plus rattachée à un compte.');
        }
        if (DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION !== $demande->getStatut()) {
            throw new \LogicException(sprintf('La demande %s n\'attend pas de confirmation.', $demande->getReference()));
        }

        $now ??= new DateTimeImmutable();
        $expire = $now->add(new DateInterval(self::VALIDITE));
        $url = $this->uriSigner->sign($this->router->generate('mes_donnees.confirmer', ['id' => $demande->getId()], UrlGeneratorInterface::ABSOLUTE_URL), $expire);
        $this->mailer->envoyerConfirmation($user, $demande, $url, $expire);
        $demande->noterEnvoiConfirmation($now);
        $this->entityManager->flush();

        return $expire;
    }
}
