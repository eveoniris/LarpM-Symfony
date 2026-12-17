<?php

declare(strict_types=1);

namespace App\Tests\Functional\Referentiel;

use App\Entity\Espece;
use App\Entity\EspeceBonus;
use App\Entity\PersonnageBonus;
use App\Tests\Factory\BonusFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Écran des bonus d'espèce : l'ajout est propagé aux membres vivants, le retrait passe par un POST avec jeton CSRF.
 *
 * DAMA bundle annule chaque test.
 */
#[Group('functional')]
class EspeceBonusEcranTest extends WebTestCase
{
    public function testAjoutPuisRetraitPropagesAuxMembres(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $espece = EspeceFactory::createOne(['nom' => 'Espece-Ecran']);
        $membre = PersonnageFactory::createOne(['vivant' => true]);
        $espece->addPersonnage($membre);
        $bonusId = (int) BonusFactory::createOne()->getId();
        $em->flush();
        $especeId = (int) $espece->getId();
        $membreId = (int) $membre->getId();
        $em->clear();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_COHERENCE']]));

        $crawler = $client->request('GET', '/espece/' . $especeId . '/bonus');
        static::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Ajouter le bonus')->form();
        $form['form[bonus]'] = (string) $bonusId;
        $client->submit($form);

        $em->clear();
        static::assertCount(1, $em->getRepository(PersonnageBonus::class)->findBy(['personnage' => $membreId, 'bonus' => $bonusId]));
        $especeBonus = $em->getRepository(EspeceBonus::class)->findOneBy(['espece' => $especeId, 'bonus' => $bonusId]);
        static::assertInstanceOf(EspeceBonus::class, $especeBonus);
        $adresse = '/espece/' . $especeId . '/bonus/' . (int) $especeBonus->getId() . '/delete';

        // Un simple lien (GET) ne supprime plus rien
        $client->request('GET', $adresse);
        static::assertResponseStatusCodeSame(405);

        $crawler = $client->request('GET', '/espece/' . $especeId . '/bonus');
        $client->submit($crawler->filter('form[action="' . $adresse . '"]')->form());

        $em->clear();
        static::assertCount(0, $em->getRepository(PersonnageBonus::class)->findBy(['personnage' => $membreId, 'bonus' => $bonusId]));
        static::assertCount(0, $em->getRepository(EspeceBonus::class)->findBy(['espece' => $especeId]));
        static::assertNotNull($em->find(Espece::class, $especeId));
    }
}
