<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\EventListener\RestrictionsObligatoiresSubscriber;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Restrictions alimentaires non confirmées : blocage si inscrit à un GN à venir, pastille sinon.
 */
#[Group('functional')]
class RestrictionsObligatoiresTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function utilisateur(?DateTime $saisie, ?string $debutGn = null): User
    {
        $user = UserFactory::createOne(['restrictionsSaisiesLe' => $saisie]);
        if (null !== $debutGn) {
            $gn = GnFactory::createOne(['date_debut' => new DateTime($debutGn), 'date_fin' => new DateTime($debutGn . ' +2 days')]);
            ParticipantFactory::createOne(['gn' => $gn, 'user' => $user]);
        }

        return $user;
    }

    private function url(string $route): string
    {
        return static::getContainer()->get('router')->generate($route);
    }

    public function testInscritAUnGnAVenirSansSaisieEstRenvoyeVersLaSaisie(): void
    {
        $this->client->loginUser($this->utilisateur(null, '+1 month'));

        $this->client->request('GET', $this->url('user.self'));

        static::assertResponseRedirects($this->url(RestrictionsObligatoiresSubscriber::ROUTE_SAISIE));
        $this->client->followRedirect();
        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Vous êtes inscrit à un GN à venir');
    }

    public function testLaSaisieEtLaDeconnexionRestentAccessibles(): void
    {
        $this->client->loginUser($this->utilisateur(null, '+1 month'));

        $this->client->request('GET', $this->url(RestrictionsObligatoiresSubscriber::ROUTE_SAISIE));
        static::assertResponseIsSuccessful();

        $this->client->request('GET', $this->url('app_logout'));
        static::assertResponseRedirects();
        static::assertStringNotContainsString($this->url(RestrictionsObligatoiresSubscriber::ROUTE_SAISIE), (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testApresConfirmationPlusDeBlocage(): void
    {
        $this->client->loginUser($this->utilisateur(new DateTime(), '+1 month'));

        $this->client->request('GET', $this->url('user.self'));

        static::assertResponseIsSuccessful();
        static::assertSelectorNotExists('[data-restrictions-a-faire]');
    }

    public function testSansGnAVenirPasDeBlocageMaisUnePastille(): void
    {
        $this->client->loginUser($this->utilisateur(null, '-1 year'));

        $this->client->request('GET', $this->url('user.self'));

        static::assertResponseIsSuccessful();
        static::assertSelectorExists('[data-restrictions-a-faire]');
        static::assertSelectorTextContains('.dropdown-menu', 'Mes restrictions alimentaires');
    }
}
