<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Fiche de personnage : lien « Ouvrir dans l'application » (Android, propriétaire, bêta).
 */
#[Group('functional')]
final class LienApplicationTest extends WebTestCase
{
    private const string ANDROID = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/130.0 Mobile';
    private const string IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15';
    private const string LIEN = 'a[href^="intent://"]';

    public function testLeLienEstProposeAuProprietaireSurAndroid(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $user = UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_BETA_TEST']]);
        $id = (string) PersonnageFactory::createOne(['user' => $user])->getId();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/personnage/' . $id, server: ['HTTP_USER_AGENT' => self::ANDROID]);

        self::assertResponseIsSuccessful();
        self::assertSame(
            'intent://larpmanager.eveoniris.com/personnage/'
            . $id
            . '#Intent;scheme=https;package=com.eveoniris.larpmcompagnon;S.browser_fallback_url='
            . 'https%3A%2F%2Flarpmanager.eveoniris.com%2Fpersonnage%2F'
            . $id
            . ';end',
            $crawler->filter(self::LIEN)->attr('href'),
        );

        $client->request('GET', '/personnage/' . $id, server: ['HTTP_USER_AGENT' => self::IPHONE]);

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists(self::LIEN);
    }

    public function testLeLienEstAbsentHorsBeta(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $id = (string) PersonnageFactory::createOne(['user' => $user])->getId();
        $client->loginUser($user);

        $client->request('GET', '/personnage/' . $id, server: ['HTTP_USER_AGENT' => self::ANDROID]);

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists(self::LIEN);
    }
}
