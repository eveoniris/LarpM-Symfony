<?php

declare(strict_types=1);

namespace App\Tests\Functional\Territoire;

use App\Entity\LogAction;
use App\Entity\Territoire;
use App\Enum\LogActionType;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Territoire\Trait\JetonCarteTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Enregistrement du zonage d'un territoire depuis la carte (POST /world/countries/{id}/update).
 */
#[Group('functional')]
class TerritoireZonageTest extends WebTestCase
{
    use JetonCarteTrait;

    private const GEOM = '{"type":"Feature","properties":{},"geometry":{"type":"Polygon","coordinates":[[[0,0],[1,0],[1,-1],[0,0]]]}}';

    public function testUnCartographeEnregistreLeZonage(): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_CARTOGRAPHE']]));
        $jeton = $this->jetonCarte($client);

        $client->request('POST', '/world/countries/' . $territoire->getId() . '/update', ['geom' => self::GEOM, 'color' => '#336699', '_token' => $jeton]);

        static::assertResponseIsSuccessful();
        $reponse = json_decode((string) $client->getResponse()->getContent(), associative: true);
        static::assertSame($territoire->getId(), $reponse['id']);
        static::assertSame('#336699', $reponse['color']);

        $enregistre = static::getContainer()->get('doctrine')->getManager()->find(Territoire::class, $territoire->getId());
        static::assertNotNull($enregistre);
        static::assertSame(self::GEOM, $enregistre->getGeojson());
    }

    public function testUnZonageInvalideEstRefuse(): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_CARTOGRAPHE']]));
        $jeton = $this->jetonCarte($client);

        $client->request('POST', '/world/countries/' . $territoire->getId() . '/update', ['geom' => 'pas du json', 'color' => '#336699', '_token' => $jeton]);

        static::assertResponseStatusCodeSame(400);
    }

    public function testUnJoueurNePeutPasEnregistrerLeZonage(): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $client->request('POST', '/world/countries/' . $territoire->getId() . '/update', ['geom' => self::GEOM, 'color' => '#336699']);

        static::assertFalse($client->getResponse()->isSuccessful());
        $enregistre = static::getContainer()->get('doctrine')->getManager()->find(Territoire::class, $territoire->getId());
        static::assertNotNull($enregistre);
        static::assertNull($enregistre->getGeojson());
    }

    public function testUnEnregistrementSansJetonEstRefuse(): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_CARTOGRAPHE']]));

        $client->request('POST', '/world/countries/' . $territoire->getId() . '/update', ['geom' => self::GEOM]);

        static::assertResponseStatusCodeSame(403);
    }

    public function testUnAdminNEditePasLaCarteMaisUnSuperAdminOui(): void
    {
        $client = static::createClient();

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
        $crawler = $client->request('GET', '/world');
        static::assertResponseIsSuccessful();
        static::assertNull($crawler->filter('#map')->attr('data-jeton'));

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SUPER_ADMIN']]));
        $crawler = $client->request('GET', '/world');
        static::assertNotEmpty($crawler->filter('#map')->attr('data-jeton'));
    }

    public function testRemplacerUnTraceGardeLaCouleurEtJournaliseLAncien(): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne(['geojson' => self::GEOM, 'color' => '#112233']);
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_CARTOGRAPHE']]));
        $jeton = $this->jetonCarte($client);

        $nouveau = str_replace('[1,-1]', '[2,-2]', self::GEOM);
        $client->request('POST', '/world/countries/' . $territoire->getId() . '/update', ['geom' => $nouveau, 'color' => '', '_token' => $jeton]);

        static::assertResponseIsSuccessful();
        $em = static::getContainer()->get('doctrine')->getManager();
        $enregistre = $em->find(Territoire::class, $territoire->getId());
        static::assertSame($nouveau, $enregistre?->getGeojson());
        static::assertSame('#112233', $enregistre->getColor());

        $log = $em->getRepository(LogAction::class)->findOneBy(['type' => LogActionType::CARTE_TRACE->value]);
        static::assertSame(self::GEOM, $log?->getData()['data']['ancien_geojson'] ?? null);
    }
}
