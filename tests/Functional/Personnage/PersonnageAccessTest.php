<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TechnologieFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Functional tests for personnage detail page access control.
 *
 * DAMA bundle wraps each test in a DB transaction and rolls back automatically.
 */
#[Group('functional')]
class PersonnageAccessTest extends WebTestCase
{
    public function testPlayerCanViewOwnPersonnageDetail(): void
    {
        $client = static::createClient();

        EspeceFactory::createOne(['nom' => 'Humain']);
        $user = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user]);

        $client->loginUser($user);
        $client->request('GET', '/personnage/' . $personnage->getId());

        static::assertResponseIsSuccessful();
    }

    public function testPlayerCannotViewAnotherPlayerPersonnage(): void
    {
        $client = static::createClient();

        $owner = UserFactory::createOne();
        $viewer = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $owner]);

        // hasAccess() restricts to owner or SCENARISTE/ORGA - other players get redirected
        $client->loginUser($viewer);
        $client->request('GET', '/personnage/' . $personnage->getId());

        static::assertResponseRedirects('/access_denied');
    }

    public function testScenaristeCanViewAnyPersonnage(): void
    {
        $client = static::createClient();

        EspeceFactory::createOne(['nom' => 'Humain']);
        $owner = UserFactory::createOne();
        $scenariste = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
        $personnage = PersonnageFactory::createOne(['user' => $owner]);

        $client->loginUser($scenariste);
        $client->request('GET', '/personnage/' . $personnage->getId());

        static::assertResponseIsSuccessful();
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $client = static::createClient();

        $user = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user]);

        $client->request('GET', '/personnage/' . $personnage->getId());

        static::assertResponseRedirects();
    }

    public function testPlayerCannotExportAnotherPlayerPersonnage(): void
    {
        $client = static::createClient();

        $owner = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $owner]);

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/personnage/' . $personnage->getId() . '/export');

        static::assertResponseRedirects('/access_denied');
    }

    public function testPlayerCannotWriteChoicesForAnotherPlayerPersonnage(): void
    {
        $client = static::createClient();

        $owner = UserFactory::createOne();
        $viewer = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $owner]);
        $client->loginUser($viewer);

        foreach (['/langueCourante', '/langueCommune', '/religion/description'] as $chemin) {
            $client->request('GET', '/personnage/' . $personnage->getId() . $chemin);
            static::assertResponseRedirects('/access_denied', null, $chemin);
        }
    }

    public function testPlayerCannotChoosePotionForAnotherPlayerPersonnage(): void
    {
        $client = static::createClient();

        $owner = UserFactory::createOne();
        $viewer = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $owner]);

        $client->loginUser($viewer);
        $client->request('GET', '/personnage/' . $personnage->getId() . '/potion/1/add');

        static::assertResponseRedirects('/access_denied');
    }

    public function testOwnerIsNotDeniedOnPotionChoice(): void
    {
        $client = static::createClient();

        $owner = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $owner]);

        $client->loginUser($owner);
        $client->request('GET', '/personnage/' . $personnage->getId() . '/potion/1/add');

        // Sans trigger d'alchimie, le propriétaire est renvoyé vers sa fiche, pas vers l'accès refusé.
        static::assertResponseRedirects();
        static::assertStringNotContainsString('/access_denied', (string) $client->getResponse()->headers->get('Location'));
    }

    public function testDetailAliasRouteWorks(): void
    {
        $client = static::createClient();

        EspeceFactory::createOne(['nom' => 'Humain']);
        $user = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user]);

        $client->loginUser($user);
        $client->request('GET', '/personnage/' . $personnage->getId() . '/detail');

        static::assertResponseIsSuccessful();
    }

    public function testScenaristeCanAddTechnologieToPersonnage(): void
    {
        $client = static::createClient();

        EspeceFactory::createOne(['nom' => 'Humain']);
        $scenariste = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
        $personnage = PersonnageFactory::createOne();
        $technologie = TechnologieFactory::createOne();

        $client->loginUser($scenariste);
        $client->request('GET', '/personnage/' . $personnage->getId() . '/technologie/' . $technologie->getId() . '/add');

        static::assertResponseRedirects();
    }

    public function testScenaristeCanRemoveTechnologieFromPersonnage(): void
    {
        $client = static::createClient();

        EspeceFactory::createOne(['nom' => 'Humain']);
        $scenariste = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
        $personnage = PersonnageFactory::createOne();
        $technologie = TechnologieFactory::createOne();

        $personnage->addTechnologie($technologie);

        $client->loginUser($scenariste);
        $client->request('GET', '/personnage/' . $personnage->getId() . '/technologie/' . $technologie->getId() . '/delete');

        static::assertResponseRedirects();
    }

    /**
     * Rôles par défaut de hasAccess (orga, admin) : le joueur du personnage et l'orga passent,
     * un autre joueur et un scénariste sont refusés.
     *
     * @return iterable<string, array{?string, bool}>
     */
    public static function accesPageMagie(): iterable
    {
        yield 'joueur du personnage' => [null, true];
        yield 'autre joueur' => ['ROLE_USER', false];
        yield 'scénariste' => ['ROLE_SCENARISTE', false];
        yield 'orga' => ['ROLE_ORGA', true];
    }

    #[DataProvider('accesPageMagie')]
    public function testAccesALaPageMagieSelonLaRelation(?string $role, bool $autorise): void
    {
        $client = static::createClient();

        EspeceFactory::createOne(['nom' => 'Humain']);
        $joueur = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $joueur]);
        $visiteur = null === $role ? $joueur : UserFactory::createOne(['roles' => [$role]]);

        $client->loginUser($visiteur);
        $client->request('GET', '/personnage/' . $personnage->getId() . '/magie');

        if ($autorise) {
            static::assertResponseIsSuccessful();
        } else {
            static::assertResponseRedirects('/access_denied');
        }
    }

    public function testLeJoueurPeutExporterSonPersonnage(): void
    {
        $client = static::createClient();

        EspeceFactory::createOne(['nom' => 'Humain']);
        $joueur = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $joueur]);

        $client->loginUser($joueur);
        $client->request('GET', '/personnage/' . $personnage->getId() . '/export');

        static::assertResponseIsSuccessful();
    }
}
