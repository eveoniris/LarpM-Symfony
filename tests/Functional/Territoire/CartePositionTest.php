<?php

declare(strict_types=1);

namespace App\Tests\Functional\Territoire;

use App\Command\CartePositionsReprise;
use App\Entity\LogAction;
use App\Entity\Territoire;
use App\Enum\LogActionType;
use App\Repository\TerritoireRepository;
use App\Service\CarteGeometrieService;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Territoire\Trait\JetonCarteTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Position des icônes d'un fief : choisie à la main, ou automatique quand elle est vide.
 */
#[Group('functional')]
class CartePositionTest extends WebTestCase
{
    use JetonCarteTrait;

    private const string POINT = '{"type":"Feature","properties":{"nom":"intrus"},"geometry":{"type":"Point","coordinates":[11.5,-20.123456]}}';
    private const string CARRE = '{"type":"Feature","properties":{},"geometry":{"type":"Polygon","coordinates":[[[10,-20],[14,-20],[14,-24],[10,-24],[10,-20]]]}}';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testUnCartographePlaceUnFiefPuisRevientALAutomatique(): void
    {
        $id = (int) TerritoireFactory::createOne()->getId();
        $this->connecter('ROLE_CARTOGRAPHE');
        $jeton = $this->jetonCarte($this->client);

        $this->client->request('POST', '/world/magna-carta/territoires/' . $id . '/position', ['geojson' => self::POINT, '_token' => $jeton]);
        static::assertResponseIsSuccessful();
        static::assertSame([11.5, -20.1235], $this->position($id));
        $this->client->request('GET', '/world/magna-carta/territoires');
        static::assertSame([11.5, -20.1235], $this->reponse()[$id]['position']);

        $this->client->request('POST', '/world/magna-carta/territoires/' . $id . '/position/delete', ['_token' => $jeton]);
        static::assertResponseIsSuccessful();
        static::assertNull($this->position($id));
        $this->client->request('GET', '/world/magna-carta/territoires');
        static::assertArrayNotHasKey($id, $this->reponse());

        static::assertSame(2, $this->em()->getRepository(LogAction::class)->count(['type' => LogActionType::CARTE_POSITION->value]));
    }

    public function testPositionRefusee(): void
    {
        $id = (int) TerritoireFactory::createOne()->getId();
        $adresse = '/world/magna-carta/territoires/' . $id . '/position';

        $this->connecter('ROLE_SCENARISTE');
        foreach ([$adresse, $adresse . '/delete'] as $route) {
            $this->client->request('POST', $route, ['geojson' => self::POINT, '_token' => $this->jetonCarte($this->client)]);
            static::assertFalse($this->client->getResponse()->isSuccessful(), $route);
        }

        $this->connecter('ROLE_CARTOGRAPHE');
        foreach ([$adresse, $adresse . '/delete'] as $route) {
            $this->client->request('POST', $route, ['geojson' => self::POINT, '_token' => 'faux']);
            static::assertResponseStatusCodeSame(403);
        }
        $jeton = $this->jetonCarte($this->client);
        foreach (['', self::CARRE, str_replace('11.5', replace: '999', subject: self::POINT)] as $geojson) {
            $this->client->request('POST', $adresse, ['geojson' => $geojson, '_token' => $jeton]);
            static::assertResponseStatusCodeSame(400);
        }
        static::assertNull($this->position($id));
    }

    public function testLaRepriseNEcraseRienEtResteDansLeTrace(): void
    {
        [$aReprendre, $dejaPlace, $sansTrace, $horsTrace] = array_map(static fn (): int => (int) TerritoireFactory::createOne()->getId(), range(1, 4));
        foreach ([$aReprendre, $dejaPlace, $horsTrace] as $id) {
            $this->em()->find(Territoire::class, $id)?->setGeojson(self::CARRE);
        }
        $this->em()->find(Territoire::class, $dejaPlace)?->setCartePosition([13.5, -23.5]);
        $this->em()->flush();

        $fichier = (string) tempnam(sys_get_temp_dir(), 'positions');
        file_put_contents($fichier, json_encode(
            [
                $aReprendre => [11.5, -21.5],
                $dejaPlace => [11.5, -21.5],
                $sansTrace => [11.5, -21.5],
                $horsTrace => [50.5, -50.5],
                999999 => [11.5, -21.5],
            ],
            \JSON_THROW_ON_ERROR,
        ));
        $conteneur = static::getContainer();
        $commande = new CommandTester(new CartePositionsReprise($this->em(), $conteneur->get(TerritoireRepository::class), $conteneur->get(CarteGeometrieService::class), $fichier));

        $commande->execute([]);
        static::assertNull($this->position($aReprendre), 'La simulation ne doit rien écrire');

        $commande->execute(['--apply' => true]);
        $commande->assertCommandIsSuccessful();
        unlink($fichier);
        static::assertSame([[11.5, -21.5], [13.5, -23.5], null, null], array_map($this->position(...), [$aReprendre, $dejaPlace, $sansTrace, $horsTrace]));
    }

    public function testLaPositionSeSaisitDansLaFicheDuTerritoire(): void
    {
        $id = (int) TerritoireFactory::createOne()->getId();
        $this->connecter('ROLE_ORGA');

        // saisie, champ attendu en base, page renvoyée
        $saisies = [
            ['11.5, -20.5', [11.5, -20.5], true],
            ['[12.123456,-21.5]', [12.1235, -21.5], true],
            ['12.1235', [12.1235, -21.5], false],
            ['999, -21.5', [12.1235, -21.5], false],
            ['sur une île', [12.1235, -21.5], false],
            ['', null, true],
        ];
        foreach ($saisies as [$saisie, $attendu, $accepte]) {
            $page = $this->client->request('GET', '/territoire/' . $id . '/update');
            static::assertResponseIsSuccessful();
            $formulaire = $page->selectButton('Sauvegarder')->form();
            $formulaire['territoire[carte_position]'] = $saisie;
            $this->client->submit($formulaire);
            static::assertSame($accepte, $this->client->getResponse()->isRedirection(), $saisie);
            static::assertSame($attendu, $this->position($id), $saisie);
        }

        static::assertSame(3, $this->em()->getRepository(LogAction::class)->count(['type' => LogActionType::CARTE_POSITION->value]));
    }

    /** @return array{float, float}|null */
    private function position(int $id): ?array
    {
        $this->em()->clear();

        return $this->em()->find(Territoire::class, $id)?->getCartePosition();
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
}
