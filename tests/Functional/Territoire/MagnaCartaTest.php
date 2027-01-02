<?php

declare(strict_types=1);

namespace App\Tests\Functional\Territoire;

use App\Command\CarteVillesReprise;
use App\Entity\CarteSymbole;
use App\Entity\Construction;
use App\Entity\Fleuve;
use App\Entity\Merveille;
use App\Entity\Rarete;
use App\Entity\Ressource;
use App\Entity\Territoire;
use App\Entity\ZoneMaritime;
use App\Enum\CarteSymboleType;
use App\Enum\IconeConstruction;
use App\Repository\CarteSymboleRepository;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Territoire\Trait\JetonCarteTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Magna Carta, distincte de la carte du monde : lecture par les admins, écriture par le cartographe.
 */
#[Group('functional')]
class MagnaCartaTest extends WebTestCase
{
    use JetonCarteTrait;

    private const string POINT = '{"type":"Feature","properties":{},"geometry":{"type":"Point","coordinates":[10,-20]}}';
    private const string FLECHE = '{"type":"Feature","properties":{},"geometry":{"type":"LineString","coordinates":[[10,-20],[12,-22]]}}';

    private const string ZONE = '{"type":"Feature","properties":{},"geometry":{"type":"Polygon","coordinates":[[[10,-20],[12,-20],[12,-22],[10,-20]]]}}';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function connecter(string $role): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => [$role]]));
    }

    /** @return array<array-key, mixed> */
    private function reponse(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), associative: true, flags: \JSON_THROW_ON_ERROR);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function rolesLecture(): iterable
    {
        yield 'joueur' => ['ROLE_USER', false];
        yield 'scénariste' => ['ROLE_SCENARISTE', true];
        yield 'orga' => ['ROLE_ORGA', false];
        yield 'admin' => ['ROLE_ADMIN', true];
        yield 'cartographe' => ['ROLE_CARTOGRAPHE', true];
    }

    #[DataProvider('rolesLecture')]
    public function testMagnaCartaReserveeAuxAdmins(string $role, bool $autorise): void
    {
        $this->connecter($role);

        foreach (['/magna-carta', '/magna-carta/export', '/world/magna-carta/territoires', '/world/magna-carta/symboles', '/world/magna-carta/zones', '/world/magna-carta/fleuves'] as $page) {
            $this->client->request('GET', $page);
            static::assertSame($autorise, $this->client->getResponse()->isSuccessful(), $page);
        }

        $crawler = $this->client->request('GET', '/world');
        static::assertResponseIsSuccessful();
        static::assertCount($autorise ? 1 : 0, $crawler->filter('a[href="/magna-carta"]'));
        static::assertSame('0', $crawler->filter('#map')->attr('data-magna'));
    }

    public function testLeModeEditionSuitLesDroits(): void
    {
        // Le cartographe édite les deux cartes, le scénariste (et l'admin, qui en hérite) les seuls navires de la Magna Carta
        foreach (['ROLE_SCENARISTE' => [0, 1], 'ROLE_ADMIN' => [0, 1], 'ROLE_CARTOGRAPHE' => [1, 1]] as $role => [$monde, $magna]) {
            $this->connecter($role);
            static::assertCount($monde, $this->client->request('GET', '/world')->filter('#mode-edition'), $role);
            $page = $this->client->request('GET', '/magna-carta');
            static::assertCount($magna, $page->filter('#mode-edition'), $role);
            static::assertSame('ROLE_CARTOGRAPHE' === $role, null !== $page->filter('#map')->attr('data-jeton'), $role);
            static::assertSame('ROLE_CARTOGRAPHE' !== $role, null !== $page->filter('#map')->attr('data-jeton-navires'), $role);
        }
    }

    public function testSeulUnCartographeModifieUnFleuve(): void
    {
        $fleuve = new Fleuve('Fleuve de test', self::FLECHE);
        $this->em()->persist($fleuve);
        $this->em()->persist(new Fleuve('Autre fleuve de test', self::FLECHE));
        $this->em()->flush();
        $adresse = '/world/magna-carta/fleuves/' . $fleuve->getId();

        $this->connecter('ROLE_SCENARISTE');
        $this->client->request('POST', $adresse, ['nom' => 'Pirate', '_token' => $this->jetonCarte($this->client)]);
        static::assertFalse($this->client->getResponse()->isSuccessful());

        $this->connecter('ROLE_CARTOGRAPHE');
        $jeton = $this->jetonCarte($this->client);
        foreach ([['nom' => ' '], ['nom' => 'Autre fleuve de test'], ['geojson' => self::ZONE]] as $champs) {
            $this->client->request('POST', $adresse, [...$champs, '_token' => $jeton]);
            static::assertResponseStatusCodeSame(400);
        }
        $trace = str_replace('[12,-22]', replace: '[13,-23]', subject: self::FLECHE);
        $this->client->request('POST', $adresse, ['nom' => 'Styx', 'geojson' => $trace, '_token' => $jeton]);
        static::assertSame(['id' => $fleuve->getId(), 'nom' => 'Styx', 'geojson' => $trace], $this->reponse());
    }

    public function testCarteDuMondeEtItineraireOuvertsSansCompte(): void
    {
        $crawler = $this->client->request('GET', '/world');

        static::assertResponseIsSuccessful();
        static::assertStringContainsString('this.map.addControl(this.drawControl)', $crawler->html());
        static::assertNull($crawler->filter('#map')->attr('data-jeton'));
        static::assertCount(0, $crawler->filter('#mode-edition, #carte-panneau, a[href="/magna-carta"]'));
    }

    public function testConstructionsEtMerveillesFigurentSurLeurFief(): void
    {
        $construction = (new Construction())
            ->setLabel('Port de pêche')
            ->setDefense(0)
            ->setIcone(IconeConstruction::PORT);
        $this->em()->persist($construction);
        $id = TerritoireFactory::createOne()->getId();
        $fief = $this->em()->find(Territoire::class, $id);
        $fief?->addConstruction($construction);
        $this->em()->persist(
            (new Merveille())
                ->setNom('Grand phare')
                ->setStatut('active')
                ->setTerritoire($fief),
        );
        $this->em()->flush();

        $this->connecter('ROLE_ADMIN');
        $this->client->request('GET', '/world/magna-carta/territoires');

        static::assertSame(
            [
                ['label' => 'Port de pêche', 'icone' => 'port', 'image' => 'quartiers/port.png', 'roue' => true, 'nommee' => false],
                ['label' => 'Grand phare', 'icone' => 'merveille', 'image' => 'quartiers/merveille.png', 'roue' => true, 'nommee' => true],
            ],
            $this->reponse()[$id]['constructions'],
        );
    }

    public function testLaRessourceDessineeVientDesImportations(): void
    {
        $em = $this->em();
        $rarete = (new Rarete())
            ->setLabel('Commune')
            ->setValue(1);
        $em->persist($rarete);
        $metaux = (new Ressource())
            ->setLabel('Métaux simples')
            ->setRarete($rarete);
        $vins = (new Ressource())
            ->setLabel('Vins')
            ->setRarete($rarete);
        $em->persist($metaux);
        $em->persist($vins);
        $id = TerritoireFactory::createOne()->getId();
        $em->find(Territoire::class, $id)?->addImportation($metaux)->addExportation($vins);
        $em->flush();

        $this->connecter('ROLE_ADMIN');
        $this->client->request('GET', '/world/magna-carta/territoires');

        static::assertSame([['label' => 'Métaux simples', 'image' => 'ressources/metaux-simples.png']], $this->reponse()[$id]['ressources']);
    }

    public function testCycleDeVieDUnSymbole(): void
    {
        $gn = GnFactory::createOne();
        $autre = GnFactory::createOne();
        $this->connecter('ROLE_CARTOGRAPHE');
        $jeton = $this->jetonCarte($this->client);

        $this->client->request('POST', '/world/magna-carta/symboles', ['type' => 'raid', 'geojson' => self::POINT, 'libelle' => 'Poloponni', 'gn' => $gn->getId(), '_token' => $jeton]);
        static::assertResponseStatusCodeSame(201);
        $id = $this->reponse()['id'];

        // Le raid appartient à son opus, la route commerciale est permanente
        $this->client->request('POST', '/world/magna-carta/symboles', ['type' => 'route_commerciale', 'geojson' => self::FLECHE, 'gn' => $gn->getId(), '_token' => $jeton]);
        static::assertNull($this->reponse()['gn']);
        $this->client->request('GET', '/world/magna-carta/symboles?gn=' . $gn->getId());
        static::assertSame(['raid', 'route_commerciale'], array_column($this->reponse(), 'type'));
        $this->client->request('GET', '/world/magna-carta/symboles?gn=' . $autre->getId());
        static::assertSame(['route_commerciale'], array_column($this->reponse(), 'type'));

        // Déplacer garde le nom, renommer garde la position
        $deplace = str_replace('[10,-20]', '[11,-21]', self::POINT);
        $this->client->request('POST', '/world/magna-carta/symboles/' . $id, ['geojson' => $deplace, '_token' => $jeton]);
        static::assertSame('Poloponni', $this->reponse()['libelle']);
        $this->client->request('POST', '/world/magna-carta/symboles/' . $id, ['libelle' => 'Erlikistan', '_token' => $jeton]);
        static::assertSame($deplace, $this->reponse()['geojson']);

        $this->client->request('POST', '/world/magna-carta/symboles/' . $id . '/delete', ['_token' => $jeton]);
        static::assertResponseIsSuccessful();
        $this->em()->clear();
        static::assertNull($this->em()->find(CarteSymbole::class, $id));
    }

    public function testUnPillageAppartientASonOpus(): void
    {
        $gn = GnFactory::createOne()->getId();
        $autre = GnFactory::createOne()->getId();
        $this->connecter('ROLE_CARTOGRAPHE');
        $jeton = $this->jetonCarte($this->client);

        $this->client->request('POST', '/world/magna-carta/symboles', ['type' => 'pillage', 'geojson' => self::POINT, 'gn' => $gn, '_token' => $jeton]);
        static::assertResponseStatusCodeSame(201);
        $this->client->request('GET', '/world/magna-carta/symboles?gn=' . $gn);
        static::assertSame(['pillage'], array_column($this->reponse(), 'type'));
        $this->client->request('GET', '/world/magna-carta/symboles?gn=' . $autre);
        static::assertSame([], $this->reponse());
    }

    public function testLaRepriseDesVillesPeutEtreRelancee(): void
    {
        $this->connecter('ROLE_CARTOGRAPHE');
        // déjà posée ailleurs par un cartographe : elle reste où elle est
        $tarantia = (new CarteSymbole(CarteSymboleType::CAPITALE, self::POINT))->setLibelle('Tarantia');
        $this->em()->persist($tarantia);
        $this->em()->flush();

        $fichier = \dirname(__DIR__, 3) . '/config/carte_villes.json';
        $commande = new CommandTester(new CarteVillesReprise($this->em(), static::getContainer()->get(CarteSymboleRepository::class), $fichier));
        $nombre = fn (): int => $this->em()->getRepository(CarteSymbole::class)->count(['gn' => null]);

        $commande->execute([]);
        $this->em()->clear();
        static::assertSame(1, $nombre(), 'La simulation ne doit rien écrire');

        foreach ([1, 2] as $passage) {
            $commande->execute(['--apply' => true]);
            $commande->assertCommandIsSuccessful();
            static::assertSame(209, $nombre(), 'Passage ' . $passage);
        }

        // Permanentes : visibles quel que soit l'opus
        $this->client->request('GET', '/world/magna-carta/symboles?gn=' . GnFactory::createOne()->getId());
        static::assertSame(['capitale' => 29, 'ville' => 180], array_count_values(array_column($this->reponse(), 'type')));
    }

    public function testChaqueImageDeSymboleExiste(): void
    {
        foreach (CarteSymboleType::cases() as $type) {
            if (null !== $type->getImage()) {
                static::assertFileExists(\dirname(__DIR__, 3) . '/public/img/magna-carta/' . $type->getImage());
            }
        }
    }

    public function testDemandesInvalidesRefusees(): void
    {
        $gn = GnFactory::createOne()->getId();
        $this->connecter('ROLE_CARTOGRAPHE');
        $jeton = $this->jetonCarte($this->client);

        $demandes = [
            [403, ['type' => 'raid', 'geojson' => self::POINT, 'gn' => $gn]],
            [400, ['type' => 'dragon', 'geojson' => self::POINT, 'gn' => $gn, '_token' => $jeton]],
            [400, ['type' => 'conquete', 'geojson' => self::POINT, 'gn' => $gn, '_token' => $jeton]],
            [400, ['type' => 'raid', 'geojson' => self::POINT, '_token' => $jeton]],
        ];
        foreach ($demandes as [$statut, $champs]) {
            $this->client->request('POST', '/world/magna-carta/symboles', $champs);
            static::assertResponseStatusCodeSame($statut);
        }
    }

    public function testUnAdminNePosePasDeSymbole(): void
    {
        $symbole = new CarteSymbole(CarteSymboleType::EXPLORATION, self::POINT);
        $this->em()->persist($symbole);
        $this->em()->flush();
        $this->connecter('ROLE_ADMIN');
        $jeton = $this->jetonCarte($this->client);

        foreach (['', '/' . $symbole->getId(), '/' . $symbole->getId() . '/delete'] as $suite) {
            $this->client->request('POST', '/world/magna-carta/symboles' . $suite, ['type' => 'exploration', 'geojson' => self::POINT, '_token' => $jeton]);
            static::assertFalse($this->client->getResponse()->isSuccessful());
        }
    }

    private function creerZone(string $nom): int
    {
        $zone = new ZoneMaritime($nom, self::ZONE);
        $this->em()->persist($zone);
        $this->em()->flush();

        return (int) $zone->getId();
    }

    public function testUnCartographeRenommeEtRetraceUneZoneMaritime(): void
    {
        $id = $this->creerZone('Mer de test');
        $this->connecter('ROLE_CARTOGRAPHE');
        $jeton = $this->jetonCarte($this->client);
        $adresse = '/world/magna-carta/zones/' . $id;

        // Renommer garde le tracé, retracer garde le nom
        $this->client->request('POST', $adresse, ['nom' => ' Baie de test ', '_token' => $jeton]);
        static::assertSame(['id' => $id, 'nom' => 'Baie de test', 'geojson' => self::ZONE], $this->reponse());
        $trace = str_replace('[12,-22]', replace: '[13,-23]', subject: self::ZONE);
        $this->client->request('POST', $adresse, ['geojson' => $trace, '_token' => $jeton]);
        static::assertSame(['id' => $id, 'nom' => 'Baie de test', 'geojson' => $trace], $this->reponse());

        $this->client->request('GET', '/world/magna-carta/zones');
        static::assertContains(['id' => $id, 'nom' => 'Baie de test', 'geojson' => $trace], $this->reponse());
    }

    public function testModificationsDeZoneInvalidesRefusees(): void
    {
        $id = $this->creerZone('Mer de test');
        $this->creerZone('Autre mer de test');
        $this->connecter('ROLE_CARTOGRAPHE');
        $jeton = $this->jetonCarte($this->client);

        $demandes = [
            [403, ['nom' => 'Sans jeton']],
            [400, ['nom' => ' ', '_token' => $jeton]],
            [400, ['nom' => str_repeat('a', times: 101), '_token' => $jeton]],
            [400, ['nom' => 'Autre mer de test', '_token' => $jeton]],
            [400, ['geojson' => self::POINT, '_token' => $jeton]],
        ];
        foreach ($demandes as [$statut, $champs]) {
            $this->client->request('POST', '/world/magna-carta/zones/' . $id, $champs);
            static::assertResponseStatusCodeSame($statut);
        }

        $this->em()->clear();
        static::assertSame('Mer de test', $this->em()->find(ZoneMaritime::class, $id)?->getNom());
    }

    public function testUnAdminNeModifiePasUneZone(): void
    {
        $id = $this->creerZone('Mer de test');
        $this->connecter('ROLE_ADMIN');

        $this->client->request('POST', '/world/magna-carta/zones/' . $id, ['nom' => 'Pirate', '_token' => $this->jetonCarte($this->client)]);

        static::assertFalse($this->client->getResponse()->isSuccessful());
        $this->em()->clear();
        static::assertSame('Mer de test', $this->em()->find(ZoneMaritime::class, $id)?->getNom());
    }

    public function testLExportPorteSurLOpusDemande(): void
    {
        GnFactory::createOne(['label' => 'Opus actif', 'actif' => true]);
        $ancien = GnFactory::createOne(['label' => 'Opus passé', 'actif' => false]);
        $this->connecter('ROLE_SCENARISTE');

        $lien = $this->client->request('GET', '/magna-carta')->filter('#export-magna')->attr('href');
        static::assertStringStartsWith('/magna-carta/export?gn=', (string) $lien);

        $carte = $this->client->request('GET', '/magna-carta/export?gn=' . $ancien->getId())->filter('#export-carte');
        static::assertSame((string) $ancien->getId(), $carte->attr('data-gn'));
        static::assertSame('Opus passé', $carte->attr('data-opus'));

        // La légende reçoit des listes JSON, sans l'ancien symbole « navire »
        $symboles = json_decode((string) $carte->attr('data-symboles'), associative: true, flags: \JSON_THROW_ON_ERROR);
        static::assertTrue(array_is_list($symboles));
        static::assertNotContains('navire', array_column($symboles, 'type'));
        $quartiers = json_decode((string) $carte->attr('data-quartiers'), associative: true, flags: \JSON_THROW_ON_ERROR);
        static::assertTrue(array_is_list($quartiers));
        static::assertContains('Forteresse', array_column($quartiers, 'label'));

        $this->client->request('GET', '/magna-carta/export?gn=999999');
        static::assertResponseIsSuccessful();
    }

    public function testLesScriptsDeLaCarteRespectentLaCsp(): void
    {
        $this->connecter('ROLE_ADMIN');

        $crawler = $this->client->request('GET', '/magna-carta');

        static::assertResponseIsSuccessful();
        $export = $this->client->request('GET', '/magna-carta/export');
        static::assertResponseIsSuccessful();
        $scripts = array_unique([
            ...$crawler->filter('script[src*="/worldmap/"]')->extract(['src']),
            ...$export->filter('script[src*="/worldmap/"]')->extract(['src']),
        ]);
        static::assertNotEmpty($scripts);
        foreach ($scripts as $script) {
            $chemin = \dirname(__DIR__, levels: 3) . '/public' . parse_url($script, \PHP_URL_PATH);
            // Sans 'unsafe-eval' dans la CSP, un script qui génère du code à la volée ne se charge pas
            static::assertDoesNotMatchRegularExpression('/\bnew Function\b|(?<![\w.])eval\(/', (string) file_get_contents($chemin), $script);
        }
    }
}
