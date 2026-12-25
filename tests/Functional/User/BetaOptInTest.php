<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Entity\User;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Le nouveau thème est celui par défaut : chaque compte peut revenir à l'ancien, depuis son propre profil.
 */
#[Group('functional')]
class BetaOptInTest extends WebTestCase
{
    public function testUnJoueurSansRolePeutRevenirALAncienTheme(): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne(['roles' => ['ROLE_USER'], 'email' => 'joueur@example.test']);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/user/' . $user->getId() . '/edit');
        static::assertResponseIsSuccessful();
        static::assertCount(1, $crawler->filter('#input-ui-theme'));
        static::assertCount(0, $crawler->filter('#input-ui-theme[checked]'));
        static::assertSame('beta', $crawler->filter('html')->attr('data-ui'));

        $client->request('POST', '/user/' . $user->getId() . '/edit', [
            'email' => 'joueur@example.test',
            'ui_theme_form' => '1',
            'ui_theme' => 'ancien',
        ]);

        $fresh = static::getContainer()->get('doctrine')->getManager()->find(User::class, $user->getId());
        static::assertNotNull($fresh);
        static::assertFalse($fresh->isUiBeta());

        $crawler = $client->request('GET', '/user/' . $user->getId() . '/edit');
        static::assertCount(1, $crawler->filter('#input-ui-theme[checked]'));
        static::assertNull($crawler->filter('html')->attr('data-ui'));

        // la case décochée (champ absent) ramène au nouveau thème
        $client->request('POST', '/user/' . $user->getId() . '/edit', ['email' => 'joueur@example.test', 'ui_theme_form' => '1']);
        $fresh = static::getContainer()->get('doctrine')->getManager()->find(User::class, $user->getId());
        static::assertNotNull($fresh);
        static::assertTrue($fresh->isUiBeta());
    }

    public function testOnNePeutPasChangerLeThemeDUnAutreCompte(): void
    {
        $client = static::createClient();
        $cible = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $client->loginUser($admin);

        $client->request('POST', '/user/' . $cible->getId() . '/edit', ['email' => (string) $cible->getEmail(), 'ui_theme_form' => '1', 'ui_theme' => 'ancien']);

        $fresh = static::getContainer()->get('doctrine')->getManager()->find(User::class, $cible->getId());
        static::assertNotNull($fresh);
        static::assertTrue($fresh->isUiBeta());
    }
}
