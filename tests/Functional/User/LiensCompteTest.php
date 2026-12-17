<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Mon compte » mène à l'état civil et aux données personnelles, la page des restrictions renvoie
 * vers l'état civil et la prochaine participation, et une participation n'est modifiable que par sa
 * propriétaire.
 */
#[Group('functional')]
class LiensCompteTest extends WebTestCase
{
    public function testLiensDeMonCompte(): void
    {
        $client = static::createClient();

        $etatCivil = EtatCivilFactory::createOne();
        $client->loginUser(UserFactory::createOne(['etatCivil' => $etatCivil]));
        $client->followRedirects();
        $client->request('GET', '/self');

        static::assertResponseIsSuccessful();
        static::assertSelectorExists('#lien-mes-donnees[href="/mes-donnees"]');
        static::assertSelectorExists('#lien-etat-civil[href="/etat-civil/' . $etatCivil->getId() . '/detail"]');

        $client->request('GET', '/etat-civil/' . $etatCivil->getId() . '/detail');
        static::assertSelectorExists('a[href="/etat-civil/' . $etatCivil->getId() . '/update"]');
        $client->request('GET', '/etat-civil/' . $etatCivil->getId() . '/update');
        static::assertResponseIsSuccessful();
    }

    public function testSansEtatCivilLeLienMeneAuFormulaire(): void
    {
        $client = static::createClient();

        $client->loginUser(UserFactory::createOne());
        $client->followRedirects();
        $client->request('GET', '/self');

        static::assertSelectorExists('#lien-etat-civil[href="/user/etatCivil"]');
    }

    public function testInscriptionSansLien(): void
    {
        $client = static::createClient();

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/user/new/step3');

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'données médicales sur votre état civil');
        static::assertSelectorNotExists('.card a[href="/user/etatCivil"]');
    }

    public function testRestrictionsEtParticipation(): void
    {
        $client = static::createClient();

        $user = UserFactory::createOne();
        $participant = ParticipantFactory::createOne([
            'user' => $user,
            'gn' => GnFactory::createOne(['dateDebut' => new DateTime('+1 month'), 'dateFin' => new DateTime('+32 days')]),
        ]);
        $id = $participant->getId();
        $client->loginUser($user);
        $client->request('GET', '/user/restriction');

        static::assertResponseIsSuccessful();
        static::assertSelectorExists('a[href="/user/etatCivil"]');
        static::assertSelectorExists('a[href="/participant/' . $id . '/index"], a[href="/participant/' . $id . '"]');

        $client->request('GET', '/participant/' . $id . '/update');
        static::assertResponseIsSuccessful();

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/participant/' . $id . '/update');
        static::assertResponseRedirects('/access_denied');
    }
}
