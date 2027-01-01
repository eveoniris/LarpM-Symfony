<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Le filtre « par rôle » de /user/list doit se cumuler avec la recherche texte
 * et rester présent dans la recherche.
 */
#[Group('functional')]
class UserListRoleFilterTest extends WebTestCase
{
    public function testLeFiltreRoleSeCumuleAvecLaRecherche(): void
    {
        $client = static::createClient();

        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        UserFactory::createOne(['username' => 'zzorga_alpha', 'roles' => ['ROLE_ORGA']]);
        UserFactory::createOne(['username' => 'zzorga_beta', 'roles' => ['ROLE_ORGA']]);
        UserFactory::createOne(['username' => 'zzjoueur_alpha', 'roles' => []]);

        $client->loginUser($admin);
        $crawler = $client->request('GET', '/user/list', [
            'role_filter' => 'ROLE_ORGA',
            'list_find' => ['value' => 'alpha', 'type' => '*'],
        ]);

        static::assertResponseIsSuccessful();
        $table = $crawler->filter('table')->text();
        static::assertStringContainsString('zzorga_alpha', $table);
        static::assertStringNotContainsString('zzorga_beta', $table);
        static::assertStringNotContainsString('zzjoueur_alpha', $table);
    }

    public function testLeFiltreRoleNeRemonteQueLeRoleExact(): void
    {
        $client = static::createClient();

        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        UserFactory::createOne(['username' => 'zzsuper_only', 'roles' => ['ROLE_SUPER_ADMIN']]);
        UserFactory::createOne(['username' => 'zzadmin_only', 'roles' => ['ROLE_ADMIN']]);

        $client->loginUser($admin);
        $crawler = $client->request('GET', '/user/list', [
            'role_filter' => 'ROLE_ADMIN',
            'list_find' => ['value' => 'zz', 'type' => '*'],
        ]);

        static::assertResponseIsSuccessful();
        $table = $crawler->filter('table')->text();
        static::assertStringContainsString('zzadmin_only', $table);
        static::assertStringNotContainsString('zzsuper_only', $table);
    }

    public function testLesFormulairesSePassentLesParametres(): void
    {
        $client = static::createClient();

        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $client->loginUser($admin);
        $crawler = $client->request('GET', '/user/list', [
            'role_filter' => 'ROLE_ORGA',
            'list_find' => ['value' => 'alpha', 'type' => '*'],
            'limit' => 20,
        ]);

        static::assertResponseIsSuccessful();
        // Un seul formulaire : le rôle est un filtre de la recherche, avec la valeur choisie.
        static::assertCount(1, $crawler->filter('.search form'));
        static::assertCount(1, $crawler->filter('[name=role_filter]'));
        static::assertCount(1, $crawler->filter('.search select[name=role_filter] option[value=ROLE_ORGA][selected]'));
        static::assertStringContainsString('Rôle : ROLE_ORGA', $crawler->filter('.search .lm-chips')->text());
        // La recherche et la limite sont conservées.
        static::assertCount(1, $crawler->filter('.search input[name="list_find[value]"][value=alpha]'));
        static::assertCount(1, $crawler->filter('.search input[type=hidden][name=limit][value="20"]'));
        // Panneau d'export réservé à l'administrateur, replié par défaut.
        static::assertCount(1, $crawler->filter('details.lm-list-panel:not([open]) a[href$="ROLE_ORGA.csv"]'));
    }

    public function testLInterfaceClassiqueGardeSesDeuxFormulaires(): void
    {
        $client = static::createClient();

        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN'], 'uiBeta' => false]);
        $client->loginUser($admin);
        $crawler = $client->request('GET', '/user/list', ['role_filter' => 'ROLE_ORGA']);

        static::assertResponseIsSuccessful();
        static::assertCount(0, $crawler->filter('.lm-list-panel'));
        static::assertCount(1, $crawler->filter('select#role_filter option[value=ROLE_ORGA][selected]'));
        static::assertCount(1, $crawler->filter('#exportsCsvCollapse'));
    }
}
