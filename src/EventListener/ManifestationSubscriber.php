<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Service\Rgpd\ManifestationService;
use Gesdinet\JWTRefreshTokenBundle\Security\Http\Authenticator\RefreshTokenAuthenticator;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Debug\TraceableAuthenticator;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Throwable;

/**
 * Une connexion réussie (formulaire, « se souvenir de moi », login de l'API) est une manifestation de la
 * personne : elle repousse la purge des comptes inactifs et annule l'alerte déjà envoyée.
 *
 * Mêmes authenticators que l'historique de connexion, plus le renouvellement du jeton de l'API : c'est la
 * seule trace laissée par une personne qui reste connectée sur l'application mobile. La prise de contrôle d'un compte par un admin
 * (switch_user) ne passe pas par LoginSuccessEvent et ne compte donc pas. Un échec d'écriture ne doit
 * jamais empêcher la connexion.
 */
final readonly class ManifestationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private ManifestationService $manifestation,
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [LoginSuccessEvent::class => 'onLoginSuccess'];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        $id = $user instanceof User ? $user->getId() : null;
        if (null === $id || !$this->estUneManifestation($event->getAuthenticator())) {
            return;
        }

        try {
            $this->manifestation->enregistrer($id, connexion: true);
        } catch (Throwable $throwable) {
            $this->logger->error('Dernière manifestation non enregistrée : {message}', [
                'message' => $throwable->getMessage(),
                'exception' => $throwable,
            ]);
        }
    }

    private function estUneManifestation(AuthenticatorInterface $authenticator): bool
    {
        if ($authenticator instanceof TraceableAuthenticator) {
            $authenticator = $authenticator->getAuthenticator();
        }

        return $authenticator instanceof RefreshTokenAuthenticator || null !== LoginHistorySubscriber::resolveMethod($authenticator);
    }
}
