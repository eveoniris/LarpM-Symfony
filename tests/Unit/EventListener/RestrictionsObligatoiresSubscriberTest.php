<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\Entity\User;
use App\EventListener\RestrictionsObligatoiresSubscriber;
use DateTime;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Information à la connexion quand les restrictions alimentaires ne sont pas confirmées (hors GN à venir).
 */
class RestrictionsObligatoiresSubscriberTest extends TestCase
{
    /** @return list<string> */
    private function messagesApresConnexion(?DateTime $saisie, bool $gnAVenir, string $parefeu = 'main'): array
    {
        $user = new User();
        $user->setRestrictionsSaisiesLe($saisie);

        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn($gnAVenir ? 1 : false);
        $subscriber = new RestrictionsObligatoiresSubscriber($this->createStub(Security::class), $this->createStub(UrlGeneratorInterface::class), $connection);

        $request = new Request();
        $session = new Session(new MockArraySessionStorage());
        $request->setSession($session);
        $passport = new SelfValidatingPassport(new UserBadge('joueur', static fn (): User => $user));

        // Deux connexions de suite : le message ne doit pas être doublé.
        for ($i = 0; $i < 2; ++$i) {
            $subscriber->onLoginSuccess(new LoginSuccessEvent($this->createStub(AuthenticatorInterface::class), $passport, $this->createStub(TokenInterface::class), $request, null, $parefeu));
        }

        return $session->getFlashBag()->peek('info');
    }

    public function testSansSaisieNiGnAVenirUneInformationUnique(): void
    {
        static::assertSame([RestrictionsObligatoiresSubscriber::MESSAGE_INFO], $this->messagesApresConnexion(null, false));
    }

    public function testRienSiDejaSaisi(): void
    {
        static::assertSame([], $this->messagesApresConnexion(new DateTime(), false));
    }

    public function testRienSiGnAVenirCarLaSaisieEstImposee(): void
    {
        static::assertSame([], $this->messagesApresConnexion(null, true));
    }

    public function testRienPourLApi(): void
    {
        static::assertSame([], $this->messagesApresConnexion(null, false, 'api'));
    }
}
