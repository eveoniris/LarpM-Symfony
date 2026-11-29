<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Enum\Role;
use App\Security\AccessDeniedHandler;
use App\Security\AccessDeniedListener;
use App\Security\MultiRolesExpression;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** Refus d'accès : redirection hors API, 403 du handler, expression multi-rôles des attributs IsGranted. */
#[Group('unit')]
final class AccesRefuseTest extends TestCase
{
    public function testUnRefusHorsApiRedirigeVersLaPageAccesRefuse(): void
    {
        $event = $this->evenement('/personnage/12', new AccessDeniedException());

        (new AccessDeniedListener())->onKernelException($event);

        $reponse = $event->getResponse();
        static::assertInstanceOf(RedirectResponse::class, $reponse);
        static::assertSame('/access_denied', $reponse->getTargetUrl());
        static::assertTrue($event->isPropagationStopped());
    }

    public function testUnRefusSurLApiEstLaisseALaSecurite(): void
    {
        $event = $this->evenement('/api/joueur/personnages', new AccessDeniedException());

        (new AccessDeniedListener())->onKernelException($event);

        static::assertNull($event->getResponse());
        static::assertFalse($event->isPropagationStopped());
    }

    public function testUneAutreExceptionEstIgnoree(): void
    {
        $event = $this->evenement('/personnage/12', new \RuntimeException());

        (new AccessDeniedListener())->onKernelException($event);

        static::assertNull($event->getResponse());
    }

    public function testLeHandlerRenvoieUn403(): void
    {
        $reponse = (new AccessDeniedHandler())->handle(new Request(), new AccessDeniedException());

        static::assertSame(403, $reponse?->getStatusCode());
    }

    public function testExpressionMultiRoles(): void
    {
        static::assertSame('is_granted("ROLE_REGLE") or is_granted("ROLE_SCENARISTE")', (string) new MultiRolesExpression(Role::REGLE, Role::SCENARISTE));
        static::assertSame('is_granted("ROLE_ADMIN")', (string) new MultiRolesExpression(Role::ADMIN));
    }

    private function evenement(string $chemin, \Throwable $exception): ExceptionEvent
    {
        return new ExceptionEvent($this->createStub(HttpKernelInterface::class), Request::create($chemin), HttpKernelInterface::MAIN_REQUEST, $exception);
    }
}
