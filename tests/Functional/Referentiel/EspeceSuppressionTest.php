<?php

declare(strict_types=1);

namespace App\Tests\Functional\Referentiel;

use App\Entity\Bonus;
use App\Entity\Espece;
use App\Entity\EspeceBonus;
use App\Entity\Personnage;
use App\Entity\PersonnageBonus;
use App\Enum\PersonnageBonusSource;
use App\Enum\Status;
use App\Tests\Factory\BonusFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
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
        EspeceFactory::createOne(['nom' => 'Humain']);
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
        static::assertResponseRedirects('/espece', 303);

        $em->clear();
        static::assertNull($em->find(Espece::class, $especeId));
        foreach ($ids as $id) {
            $personnage = $em->find(Personnage::class, $id);
            static::assertInstanceOf(Personnage::class, $personnage, 'Les personnages sont conservés');
            static::assertCount(0, $personnage->getEspeces());
        }
    }

    public function testHumainEstVerrouille(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $humain = EspeceFactory::createOne(['nom' => 'Humain']);
        $humainId = (int) $humain->getId();
        $em->clear();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_COHERENCE']]));

        $client->request('GET', '/espece/' . $humainId . '/delete');
        static::assertResponseRedirects('/espece/' . $humainId . '/detail', 303);
        $crawler = $client->followRedirect();
        static::assertStringContainsString('ne peut pas être supprimée', $crawler->text());
        static::assertCount(0, $crawler->selectButton('Confirmer la suppression'));
        static::assertCount(0, $crawler->filter('a[href="/espece/' . $humainId . '/delete"]'), 'Pas de lien Supprimer pour Humain');
        static::assertCount(1, $crawler->filter('a[href="/espece/' . $humainId . '/udpate"]'), 'Le lien Modifier reste visible pour Humain');

        // Un POST forgé (jeton valide ou non) est refusé aussi
        $client->request('POST', '/espece/' . $humainId . '/delete', ['_token' => $this->jetonInvalide()]);
        static::assertResponseRedirects('/espece/' . $humainId . '/detail', 303);
        $em->clear();
        static::assertNotNull($em->find(Espece::class, $humainId), 'Humain n\'est pas supprimée');
    }

    public function testConfirmationListeLesBonusPuisPurgeCeuxDeLEspece(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        EspeceFactory::createOne(['nom' => 'Humain']);
        $espece = EspeceFactory::createOne(['nom' => 'Espece-Bonus']);
        $p1 = PersonnageFactory::createOne();
        $p2 = PersonnageFactory::createOne();
        $espece->addPersonnage($p1);
        $espece->addPersonnage($p2);
        $bonusEspece = BonusFactory::createOne(['titre' => 'Bonus-Espece-Unique', 'valeur' => 3]);
        $bonusManuel = BonusFactory::createOne(['titre' => 'Bonus-Manuel']);

        $especeBonus = new EspeceBonus();
        $especeBonus->setEspece($espece)->setBonus($bonusEspece)->setStatus(Status::ACTIVE)->setCreationDate(new DateTime());
        $em->persist($especeBonus);
        foreach ([$p1, $p2] as $p) {
            $em->persist($this->ligne($p, $bonusEspece, $espece, PersonnageBonusSource::ESPECE));
        }
        $manuel = $this->ligne($p1, $bonusManuel, $espece, PersonnageBonusSource::MANUEL);
        $em->persist($manuel);
        $em->flush();
        $especeId = (int) $espece->getId();
        $ids = [(int) $p1->getId(), (int) $p2->getId()];
        $bonusEspeceId = (int) $bonusEspece->getId();
        $manuelId = (int) $manuel->getId();
        $em->clear();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_COHERENCE']]));

        $crawler = $client->request('GET', '/espece/' . $especeId . '/delete');
        static::assertResponseIsSuccessful();
        $liste = $crawler->filter('#espece-delete-bonus')->text();
        static::assertStringContainsString('Bonus-Espece-Unique', $liste);
        static::assertStringContainsString('valeur : 3', $liste);
        static::assertStringContainsString('2 personnages', $liste);
        static::assertStringNotContainsString('Bonus-Manuel', $liste);

        $client->submit($crawler->selectButton('Confirmer la suppression')->form());
        static::assertResponseRedirects('/espece', 303);

        $em->clear();
        static::assertNull($em->find(Espece::class, $especeId));
        static::assertCount(0, $em->getRepository(EspeceBonus::class)->findBy(['bonus' => $bonusEspeceId]), 'EspeceBonus supprimé');
        static::assertCount(0, $em->getRepository(PersonnageBonus::class)->findBy(['bonus' => $bonusEspeceId]), 'Bonus d\'origine espèce purgés');
        $conserve = $em->find(PersonnageBonus::class, $manuelId);
        static::assertInstanceOf(PersonnageBonus::class, $conserve, 'Le bonus manuel est conservé');
        static::assertNull($conserve->getEspece());
        static::assertContains((int) $conserve->getPersonnage()?->getId(), $ids);
    }

    private function jetonInvalide(): string
    {
        return 'jeton-' . bin2hex(random_bytes(4));
    }

    private function ligne(Personnage $personnage, Bonus $bonus, Espece $espece, PersonnageBonusSource $source): PersonnageBonus
    {
        $ligne = new PersonnageBonus();
        $ligne->setPersonnage($personnage)->setBonus($bonus)->setEspece($espece)->setSource($source)->setStatus(Status::ACTIVE)->setCreationDate(new DateTime());

        return $ligne;
    }

    public function testPostSansJetonCsrfRefuse(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $espece = EspeceFactory::createOne(['nom' => 'Espece-Csrf']);
        $especeId = (int) $espece->getId();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_COHERENCE']]));

        $client->request('POST', '/espece/' . $especeId . '/delete', ['_token' => $this->jetonInvalide()]);
        static::assertResponseRedirects('/access_denied');
        static::assertNotNull(static::getContainer()->get(EntityManagerInterface::class)->find(Espece::class, $especeId));
    }

    public function testRoleInsuffisantRefuse(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $espece = EspeceFactory::createOne(['nom' => 'Espece-Role']);
        $especeId = (int) $espece->getId();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));

        $client->request('GET', '/espece/' . $especeId . '/delete');
        static::assertResponseRedirects('/access_denied');
        $client->request('POST', '/espece/' . $especeId . '/delete');
        static::assertResponseRedirects('/access_denied');
    }
}
