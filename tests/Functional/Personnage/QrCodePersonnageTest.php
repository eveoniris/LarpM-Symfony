<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * QR code d'un personnage : adresse complète de sa fiche, et non la page du GN de celui qui scanne.
 */
#[Group('functional')]
final class QrCodePersonnageTest extends WebTestCase
{
    public function testLeQrCodeMeneALaFicheDuPersonnage(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $gn = GnFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user]);
        ParticipantFactory::createOne([
            'user' => $user,
            'gn' => $gn,
            'groupeGn' => GroupeGnFactory::createOne(['groupe' => GroupeFactory::createOne(), 'gn' => $gn]),
            'personnage' => $personnage,
        ]);
        $id = (string) $personnage->getId();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/personnage/' . $id . '?qrCode=1');

        static::assertResponseIsSuccessful();
        $image = $crawler->filter('img.qrcode-personnage');
        static::assertCount(1, $image);

        // Même image que celle générée pour l'adresse complète de la fiche
        $attendu = static::getContainer()
            ->get('twig')
            ->createTemplate('{{ qr_code_data_uri(adresse)|raw }}')
            ->render(['adresse' => 'http://localhost/personnage/' . $id]);
        static::assertSame($attendu, $image->attr('src'));
    }
}
