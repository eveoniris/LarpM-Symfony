<?php

declare(strict_types=1);

namespace App\Tests\Functional\Religion;

use App\Tests\Factory\ReligionFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Issue #253 : un blason renseigne mais dont le fichier est absent ne doit pas faire echouer la page.
 */
#[Group('functional')]
class ReligionBlasonTest extends WebTestCase
{
    public function testDetailAffichableAvecBlasonManquant(): void
    {
        $client = static::createClient();
        $religion = ReligionFactory::createOne(['blason' => 'fichier-inexistant.png']);
        $id = $religion->getId();
        static::getContainer()->get(EntityManagerInterface::class)->clear();

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));
        $client->request('GET', '/religion/' . $id . '/detail');

        static::assertResponseIsSuccessful();
    }

    public function testRouteImageRenvoie404SiFichierManquant(): void
    {
        $client = static::createClient();
        $religion = ReligionFactory::createOne(['blason' => 'fichier-inexistant.png']);
        $id = $religion->getId();
        static::getContainer()->get(EntityManagerInterface::class)->clear();

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $client->request('GET', '/religion/' . $id . '/blason');

        static::assertResponseStatusCodeSame(404);
    }

    public function testRouteImageRenvoie404SansBlason(): void
    {
        $client = static::createClient();
        $religion = ReligionFactory::createOne();
        $id = $religion->getId();
        static::getContainer()->get(EntityManagerInterface::class)->clear();

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $client->request('GET', '/religion/' . $id . '/blason');

        static::assertResponseStatusCodeSame(404);
    }
}
