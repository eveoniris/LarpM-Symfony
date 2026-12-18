<?php

declare(strict_types=1);

namespace App\Tests\Functional\Referentiel;

use App\Entity\Espece;
use App\Entity\Personnage;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Suppression d'une espèce : avertissement avec le nombre de personnages, puis désassignation et suppression.
 *
 * DAMA bundle annule chaque test.
 */
#[Group('functional')]
class EspeceSuppressionTest extends WebTestCase
{
    public function testAvertissementPuisSuppressionRetireLEspeceDesPersonnages(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $espece = EspeceFactory::createOne(['nom' => 'Espece-Suppr']);
        $p1 = PersonnageFactory::createOne();
        $p2 = PersonnageFactory::createOne();
        $espece->addPersonnage($p1);
        $espece->addPersonnage($p2);
        $em->flush();
        $especeId = (int) $espece->getId();
        $ids = [(int) $p1->getId(), (int) $p2->getId()];
        $em->clear();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_COHERENCE']]));

        $crawler = $client->request('GET', '/espece/' . $especeId . '/delete');
        static::assertResponseIsSuccessful();
        static::assertStringContainsString('2 personnages', $crawler->filter('#espece-delete-warning')->text());
        static::assertNotNull($em->find(Espece::class, $especeId), 'Le GET ne supprime rien');

        $client->submit($crawler->selectButton('Confirmer la suppression')->form());
        static::assertResponseRedirects('/espece');

        $em->clear();
        static::assertNull($em->find(Espece::class, $especeId));
        foreach ($ids as $id) {
            $personnage = $em->find(Personnage::class, $id);
            static::assertInstanceOf(Personnage::class, $personnage, 'Les personnages sont conservés');
            static::assertCount(0, $personnage->getEspeces());
        }
    }

    public function testPostSansJetonCsrfRefuse(): void
    {
        $client = static::createClient();
        $espece = EspeceFactory::createOne(['nom' => 'Espece-Csrf']);
        $especeId = (int) $espece->getId();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_COHERENCE']]));

        $client->request('POST', '/espece/' . $especeId . '/delete', ['_token' => 'faux']);
        static::assertResponseStatusCodeSame(403);
        static::assertNotNull(static::getContainer()->get(EntityManagerInterface::class)->find(Espece::class, $especeId));
    }

    public function testRoleInsuffisantRefuse(): void
    {
        $client = static::createClient();
        $espece = EspeceFactory::createOne(['nom' => 'Espece-Role']);
        $especeId = (int) $espece->getId();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));

        $client->request('GET', '/espece/' . $especeId . '/delete');
        static::assertResponseStatusCodeSame(403);
        $client->request('POST', '/espece/' . $especeId . '/delete');
        static::assertResponseStatusCodeSame(403);
    }
}
