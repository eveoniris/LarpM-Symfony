<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Restrictions alimentaires non confirmées :
 * - inscrit à un GN à venir : chaque page renvoie vers la saisie, tant qu'elle n'est pas faite ;
 * - sinon : une information à la connexion (la pastille du menu reste jusqu'à la saisie).
 */
final readonly class RestrictionsObligatoiresSubscriber implements EventSubscriberInterface
{
    public const string ROUTE_SAISIE = 'user.restriction';

    public const string MESSAGE_BLOCAGE = 'Vous êtes inscrit à un GN à venir : indiquez vos restrictions alimentaires (ou « Aucune ») pour continuer.';

    public const string MESSAGE_INFO = 'Vous n\'avez pas encore indiqué vos restrictions alimentaires : vous pouvez le faire depuis le menu, « Mes restrictions alimentaires ».';

    /** Routes toujours accessibles : la saisie elle-même, l'inscription, la sortie, les pages d'erreur. */
    private const array ROUTES_LIBRES = [
        self::ROUTE_SAISIE,
        'app_logout',
        'app_login',
        'access_denied',
        'user.theme',
        'user.new-step1',
        'user.new-step2',
        'user.new-step3',
        'user.new-step4',
    ];

    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
        private Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Après le pare-feu (priorité 8) et le routeur (32).
            KernelEvents::REQUEST => ['onRequest', 0],
            LoginSuccessEvent::class => 'onLoginSuccess',
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $this->routeLibre($request)) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User || null !== $user->getRestrictionsSaisiesLe() || !$this->inscritAUnGnAVenir($user)) {
            return;
        }

        // Un admin qui a pris l'identité d'un joueur doit pouvoir naviguer.
        if ($this->security->isGranted('IS_IMPERSONATOR')) {
            return;
        }

        $this->ajouterFlash($request, 'alert', self::MESSAGE_BLOCAGE);
        $event->setResponse(new RedirectResponse($this->urlGenerator->generate(self::ROUTE_SAISIE)));
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ('main' !== $event->getFirewallName() || !$user instanceof User || null !== $user->getRestrictionsSaisiesLe() || $this->inscritAUnGnAVenir($user)) {
            return;
        }

        $this->ajouterFlash($event->getRequest(), 'info', self::MESSAGE_INFO);
    }

    /** Requête directe : la collection des participants peut ne pas être à jour, et il est inutile de la charger. */
    private function inscritAUnGnAVenir(User $user): bool
    {
        return (bool) $this->connection->fetchOne('SELECT 1 FROM participant p JOIN gn g ON g.id = p.gn_id WHERE p.user_id = :user AND g.date_debut > NOW() LIMIT 1', ['user' => $user->getId()]);
    }

    private function routeLibre(Request $request): bool
    {
        $route = (string) $request->attributes->get('_route');

        return \in_array($route, self::ROUTES_LIBRES, strict: true) || str_starts_with($route, '_') || str_starts_with($request->getPathInfo(), '/api');
    }

    private function ajouterFlash(Request $request, string $type, string $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if (!$session instanceof FlashBagAwareSessionInterface || \in_array($message, $session->getFlashBag()->peek($type), strict: true)) {
            return;
        }

        $session->getFlashBag()->add($type, $message);
    }
}
