<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Territoire\Trait\JetonCarteTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Matrice rôle × route du domaine Territoire / Univers.
 *
 * - Cartographe : tracé geojson de la carte (avec super admin et DEV), lecture des territoires et fiefs.
 * - Orga et Cohérence : écriture sur les territoires et fiefs, lecture de l'univers.
 */
#[Group('functional')]
class CartographeDroitsTest extends WebTestCase
{
    use JetonCarteTrait;

    private const GEOM = '{"type":"Feature","properties":{},"geometry":{"type":"Polygon","coordinates":[[[0,0],[1,0],[1,1],[0,0]]]}}';

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function traceGeojson(): iterable
    {
        yield 'cartographe' => ['ROLE_CARTOGRAPHE', true];
        yield 'super admin' => ['ROLE_SUPER_ADMIN', true];
        yield 'dev' => ['ROLE_DEV', true];
        yield 'admin' => ['ROLE_ADMIN', false];
        yield 'orga' => ['ROLE_ORGA', false];
        yield 'coherence' => ['ROLE_COHERENCE', false];
        yield 'regle' => ['ROLE_REGLE', false];
    }

    #[DataProvider('traceGeojson')]
    public function testTraceGeojson(string $role, bool $autorise): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $client->request('POST', '/world/countries/' . $territoire->getId() . '/update', ['geom' => self::GEOM, 'color' => '#336699', '_token' => $this->jetonCarte($client)]);

        static::assertSame($autorise, $client->getResponse()->isSuccessful());
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function pages(): iterable
    {
        // Écriture : orga et cohérence
        foreach (['ROLE_ORGA' => true, 'ROLE_COHERENCE' => true, 'ROLE_CARTOGRAPHE' => false, 'ROLE_REGLE' => false, 'ROLE_SCENARISTE' => false] as $role => $ok) {
            yield 'suppression ' . $role => [$role, '/territoire/{id}/delete', $ok];
        }

        // Lecture des listes de fiefs, nobles et quêtes : orga, cohérence, cartographe
        foreach (['ROLE_ORGA' => true, 'ROLE_COHERENCE' => true, 'ROLE_CARTOGRAPHE' => true, 'ROLE_REGLE' => false] as $role => $ok) {
            yield 'fiefs ' . $role => [$role, '/territoire/fief', $ok];
            yield 'nobles ' . $role => [$role, '/territoire/noble', $ok];
        }

        // Lecture de l'univers : orga, cohérence, cartographe, scénariste
        foreach (['ROLE_ORGA' => true, 'ROLE_COHERENCE' => true, 'ROLE_CARTOGRAPHE' => true, 'ROLE_SCENARISTE' => true, 'ROLE_REGLE' => false] as $role => $ok) {
            yield 'cultures ' . $role => [$role, '/culture', $ok];
            yield 'especes ' . $role => [$role, '/espece', $ok];
        }

        // Autres mondes : cohérence seulement
        foreach (['ROLE_COHERENCE' => true, 'ROLE_ORGA' => false, 'ROLE_CARTOGRAPHE' => false, 'ROLE_SCENARISTE' => false] as $role => $ok) {
            yield 'autres mondes ' . $role => [$role, '/autre-monde', $ok];
        }

        // Écriture de l'univers : cohérence seulement
        foreach (['ROLE_COHERENCE' => true, 'ROLE_ORGA' => false, 'ROLE_CARTOGRAPHE' => false] as $role => $ok) {
            yield 'ajout culture ' . $role => [$role, '/culture/add', $ok];
        }
    }

    #[DataProvider('pages')]
    public function testAccesAuxPages(string $role, string $url, bool $autorise): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $client->request('GET', str_replace('{id}', (string) $territoire->getId(), $url));

        static::assertSame($autorise, 200 === $client->getResponse()->getStatusCode(), $role . ' sur ' . $url);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function boutonModifier(): iterable
    {
        yield 'orga' => ['ROLE_ORGA', true];
        yield 'coherence' => ['ROLE_COHERENCE', true];
        yield 'admin' => ['ROLE_ADMIN', true];
        yield 'cartographe' => ['ROLE_CARTOGRAPHE', false];
        yield 'regle' => ['ROLE_REGLE', false];
    }

    #[DataProvider('boutonModifier')]
    public function testBoutonModifierDuDetail(string $role, bool $visible): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $crawler = $client->request('GET', '/territoire/' . $territoire->getId());

        static::assertResponseIsSuccessful();
        $selecteur = \sprintf('a[href*="/territoire/%d/update"]', $territoire->getId());
        static::assertSame($visible, $crawler->filter($selecteur)->count() > 0, $role);
    }
}
