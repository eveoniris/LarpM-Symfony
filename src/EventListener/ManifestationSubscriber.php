<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Service\Rgpd\ManifestationService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Throwable;

/**
 * Une connexion réussie (formulaire, « se souvenir de moi », login de l'API) est une manifestation de la
 * personne : elle repousse la purge des comptes inactifs et annule l'alerte déjà envoyée.
 *
 * Mêmes authenticators que l'historique de connexion. La prise de contrôle d'un compte par un admin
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
        if (null === $id || null === LoginHistorySubscriber::resolveMethod($event->getAuthenticator())) {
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
}
