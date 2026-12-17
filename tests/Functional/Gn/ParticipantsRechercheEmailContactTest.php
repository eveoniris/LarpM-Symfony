<?php

declare(strict_types=1);

namespace App\Tests\Functional\Gn;

use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Liste des participants d'un GN : la recherche par e-mail trouve aussi l'e-mail de contact du compte.
 */
#[Group('functional')]
class ParticipantsRechercheEmailContactTest extends WebTestCase
{
    public function testRechercheParEmailTrouveLEmailDeContact(): void
    {
        $client = static::createClient();

        $gn = GnFactory::createOne();
        $cible = UserFactory::createOne(['email' => 'zzpart-connexion@test.local']);
        $cible->setEmailContact('zzpart-joignable@test.local');
        $autre = UserFactory::createOne(['email' => 'zzpart-autre@test.local']);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        ParticipantFactory::createOne(['gn' => $gn, 'user' => $cible]);
        ParticipantFactory::createOne(['gn' => $gn, 'user' => $autre]);

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));
        foreach (['user.email', '*'] as $type) {
            $crawler = $client->request('GET', '/gn/' . $gn->getId() . '/participants', ['list_find' => ['value' => 'zzpart-joignable', 'type' => $type]]);

            static::assertResponseIsSuccessful();
            $texte = $crawler->filter('table')->text();
            static::assertStringContainsString('zzpart-connexion@test.local', $texte, $type);
            static::assertStringNotContainsString('zzpart-autre@test.local', $texte, $type);
        }
    }
}
