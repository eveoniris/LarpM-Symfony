<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design;

use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Les pages admin avec recherche utilisent le panneau de liste en bêta
 * et gardent leur mise en page dans l'interface classique.
 */
#[Group('functional')]
class PanneauListeAdminTest extends WebTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'log des actions' => ['/admin/action/logs'];
        yield 'gains de XP' => ['/admin/xp/gain'];
        yield 'utilisations de XP' => ['/admin/xp/usage'];
        yield 'scans de QR code' => ['/stats/qrCodeScanList'];
        yield 'restrictions alimentaires' => ['/restriction/list'];
    }

    #[DataProvider('pages')]
    public function testLaBetaUtiliseLePanneauDeListe(string $url): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
        $crawler = $client->request('GET', $url);

        static::assertResponseIsSuccessful();
        static::assertCount(1, $crawler->filter('section.lm-list-panel .lm-list-panel-count'));
        static::assertCount(1, $crawler->filter('section.lm-list-panel .search form'));
    }

    #[DataProvider('pages')]
    public function testLInterfaceClassiqueNAPasDePanneau(string $url): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN'], 'uiBeta' => false]));
        $crawler = $client->request('GET', $url);

        static::assertResponseIsSuccessful();
        static::assertCount(0, $crawler->filter('.lm-list-panel'));
        static::assertGreaterThan(0, $crawler->filter('.search form')->count());
    }

    public function testLeTypeDActionEstUnFiltreDeLaRecherche(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
        $premier = $client
            ->request('GET', '/admin/action/logs')
            ->filter('select[name=typeAction] option:not([value=""])')
            ->first()
            ->attr('value');

        $crawler = $client->request('GET', '/admin/action/logs', [
            'typeAction' => $premier,
            'list_find' => ['value' => 'alpha', 'type' => '*'],
            'page' => 2,
        ]);

        static::assertResponseIsSuccessful();
        static::assertCount(1, $crawler->filter('[name=typeAction]'));
        static::assertCount(1, $crawler->filter('.search select[name=typeAction] option[selected][value="' . $premier . '"]'));
        static::assertCount(1, $crawler->filter('.search input[name="list_find[value]"][value=alpha]'));
    }
}
