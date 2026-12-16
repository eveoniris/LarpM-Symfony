<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Sur /user/list, une recherche par e-mail (ou tout critère) trouve aussi l'e-mail de contact du compte.
 */
#[Group('functional')]
class UserListEmailContactTest extends WebTestCase
{
    public function testRechercheParEmailTrouveLEmailDeContact(): void
    {
        $client = static::createClient();

        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $cible = UserFactory::createOne(['username' => 'zzcontact_cible', 'roles' => [], 'email' => 'zzconnexion.cible@example.org']);
        $cible->setEmailContact('zzperso.joignable@example.net');
        UserFactory::createOne(['username' => 'zzcontact_autre', 'roles' => []]);
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->loginUser($admin);
        foreach (['user.email', '*', 'user.email_contact'] as $type) {
            $crawler = $client->request('GET', '/user/list', ['list_find' => ['value' => 'zzperso.joignable', 'type' => $type]]);

            static::assertResponseIsSuccessful();
            $table = $crawler->filter('table')->text();
            static::assertStringContainsString('zzcontact_cible', $table, $type);
            static::assertStringNotContainsString('zzcontact_autre', $table, $type);
            static::assertStringContainsString('zzperso.joignable@example.net', $table, 'adresse de contact affichée à l\'admin');
        }

        // L'adresse de connexion reste trouvée par le type « Email ».
        $crawler = $client->request('GET', '/user/list', ['list_find' => ['value' => 'zzconnexion.cible', 'type' => 'user.email']]);
        static::assertStringContainsString('zzcontact_cible', $crawler->filter('table')->text());
    }
}
