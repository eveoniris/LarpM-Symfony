<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\UserFactory;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

#[Group('functional')]
#[Group('SEC-01')]
class ApiJoueurCatalogueTest extends WebTestCase
{
    public function testLesElementsSecretsNeSontPasListes(): void
    {
        $client = static::createClient();
        $visible = LangueFactory::createOne(['secret' => false]);
        $secrete = LangueFactory::createOne(['secret' => true]);
        $user = UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_BETA_TEST']]);
        $jeton = $this->jeton($user);

        $client->request(Request::METHOD_GET, '/api/joueur/retour-catalogue', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $jeton]);

        $this->assertResponseIsSuccessful();
        $ids = array_column(json_decode((string) $client->getResponse()->getContent(), true)['langues'], 'id');
        static::assertContains($visible->getId(), $ids);
        static::assertNotContains($secrete->getId(), $ids);
    }

    public function testReserveAuxBetaTesteurs(): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $jeton = $this->jeton($user);

        $client->request(Request::METHOD_GET, '/api/joueur/retour-catalogue', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $jeton]);

        $this->assertResponseStatusCodeSame(403);
    }

    private function jeton(User $user): string
    {
        // Le jeton embarque l'IP et l'agent de la requête courante : il en faut une.
        static::getContainer()->get(RequestStack::class)->push(Request::create('/'));

        return static::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
    }
}
