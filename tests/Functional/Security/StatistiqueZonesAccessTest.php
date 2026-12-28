<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Factory\GnFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Droits par zone des statistiques (issue 272, décision D2).
 */
#[Group('functional')]
class StatistiqueZonesAccessTest extends WebTestCase
{
    private const array GESTION = ['ROLE_ORGA', 'ROLE_GESTION', 'ROLE_STATISTIQUE', 'ROLE_ADMIN'];
    private const array LOGISTIQUE = ['ROLE_ORGA', 'ROLE_STOCK', 'ROLE_STATISTIQUE', 'ROLE_ADMIN'];
    private const array JEU = ['ROLE_SCENARISTE', 'ROLE_REGLE', 'ROLE_STATISTIQUE', 'ROLE_ADMIN'];
    private const array ROLES = [
        'ROLE_USER',
        'ROLE_ORGA',
        'ROLE_GESTION',
        'ROLE_STOCK',
        'ROLE_SCENARISTE',
        'ROLE_REGLE',
        'ROLE_STATISTIQUE',
        'ROLE_ADMIN',
    ];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /**
     * @return iterable<string, array{string, list<string>, int}> url, rôles acceptés, statut attendu s'il est accepté
     */
    public static function routes(): iterable
    {
        $tous = array_values(array_unique([...self::GESTION, ...self::LOGISTIQUE, ...self::JEU]));

        yield 'tableau de bord' => ['/statistique', $tous, 200];
        yield 'inscriptions' => ['/statistique/inscriptions', self::GESTION, 200];
        yield 'groupes' => ['/statistique/groupes', self::GESTION, 200];
        yield 'logistique' => ['/statistique/logistique', self::LOGISTIQUE, 200];
        yield 'familles' => ['/statistique/familles', self::JEU, 200];
        yield 'export des chiffres' => ['/statistique/export/chiffres.csv', self::GESTION, 200];
        yield 'export des classes' => ['/statistique/export/classes.csv', self::JEU, 200];
        // Socles sans indicateur : un rôle accepté n'obtient encore aucun fichier.
        yield 'export inscriptions' => ['/statistique/inscriptions/export/x.csv', self::GESTION, 404];
        yield 'export groupes' => ['/statistique/groupes/export/x.csv', self::GESTION, 404];
        yield 'export logistique' => ['/statistique/logistique/export/x.csv', self::LOGISTIQUE, 404];
        yield 'export familles' => ['/statistique/familles/export/x.csv', self::JEU, 404];
        yield 'export familles familles' => ['/statistique/familles/export/familles.csv', self::JEU, 200];
        yield 'export familles niveaux' => ['/statistique/familles/export/niveaux.csv', self::JEU, 200];
        yield 'export familles raresPersonnages' => ['/statistique/familles/export/raresPersonnages.csv', self::JEU, 200];
        yield 'export familles raresGroupes' => ['/statistique/familles/export/raresGroupes.csv', self::JEU, 200];
        yield 'export familles hautNiveau' => ['/statistique/familles/export/hautNiveau.csv', self::JEU, 200];
        yield 'export familles alertes' => ['/statistique/familles/export/alertes.csv', self::JEU, 200];
        yield 'export familles groupes' => ['/statistique/familles/export/groupes.csv', self::JEU, 200];
        yield 'export familles classesGenres' => ['/statistique/familles/export/classesGenres.csv', self::JEU, 200];
        yield 'export familles classesAges' => ['/statistique/familles/export/classesAges.csv', self::JEU, 200];
    }

    /**
     * @param list<string> $acceptes
     */
    #[DataProvider('routes')]
    public function testAccesParRole(string $url, array $acceptes, int $statut): void
    {
        GnFactory::createOne(['actif' => true]);

        $this->client->request('GET', $url);
        static::assertResponseRedirects('/access_denied', message: 'anonyme');

        foreach (self::ROLES as $role) {
            $this->client->loginUser(UserFactory::createOne(['roles' => [$role]]));
            $this->client->request('GET', $url);

            if (\in_array($role, $acceptes, true)) {
                static::assertResponseStatusCodeSame($statut, $role);
            } else {
                static::assertResponseRedirects('/access_denied', message: $role);
            }
        }
    }

    public function testBlocsDuTableauDeBordSelonLaZone(): void
    {
        GnFactory::createOne(['actif' => true]);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));
        $this->client->request('GET', '/statistique');
        static::assertSelectorExists('a[href*="/statistique/export/chiffres.csv"]');
        static::assertSelectorNotExists('canvas#chart-classes');

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', '/statistique');
        static::assertSelectorExists('canvas#chart-classes');
        static::assertSelectorNotExists('a[href*="/statistique/export/chiffres.csv"]');

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));
        $this->client->request('GET', '/statistique');
        static::assertSelectorNotExists('canvas#chart-classes');
        static::assertSelectorNotExists('a[href*="/statistique/export/chiffres.csv"]');
        static::assertSelectorExists('a[href*="/statistique/logistique"]');
        static::assertSelectorNotExists('a[href*="/statistique/familles"]');
    }

    public function testLesRapportsExistantsGardentLeursDroits(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));
        $this->client->request('GET', '/stats/list');

        static::assertResponseRedirects('/access_denied');
    }
}
