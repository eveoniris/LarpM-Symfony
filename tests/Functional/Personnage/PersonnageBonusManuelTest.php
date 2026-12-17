<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Entity\Bonus;
use App\Entity\Personnage;
use App\Entity\PersonnageBonus;
use App\Enum\BonusPeriode;
use App\Enum\BonusType;
use App\Enum\PersonnageBonusSource;
use App\Enum\Status;
use App\Service\PersonnageRessourceService;
use App\Tests\Factory\BonusFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Un scénariste donne directement un bonus à un personnage (source MANUEL) et peut le retirer.
 *
 * DAMA bundle annule chaque test.
 */
#[Group('functional')]
class PersonnageBonusManuelTest extends WebTestCase
{
    private const string TITRE = 'Bonus-Manuel-Scenariste';

    /**
     * @return array{0: int, 1: int} identifiants du personnage et du bonus
     */
    private function preparer(): array
    {
        EspeceFactory::createOne(['nom' => 'Humain']);
        $personnage = PersonnageFactory::createOne(['user' => UserFactory::createOne()]);
        $bonus = BonusFactory::createOne([
            'titre' => self::TITRE,
            'type' => BonusType::RENOMME->value,
            'periode' => BonusPeriode::CONSTANT->value,
            'valeur' => 2,
        ]);

        return [(int) $personnage->getId(), (int) $bonus->getId()];
    }

    private function donner(KernelBrowser $client, int $personnageId, int $bonusId): void
    {
        $crawler = $client->request('GET', '/personnage/' . $personnageId . '/bonus/add');
        static::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Donner le bonus')->form();
        $form['form[bonus]'] = (string) $bonusId;
        $client->submit($form);
    }

    /**
     * @return list<PersonnageBonus>
     */
    private function lignesManuelles(int $personnageId): array
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();

        return static::getContainer()
            ->get(EntityManagerInterface::class)
            ->getRepository(PersonnageBonus::class)
            ->findBy([
                'personnage' => $personnageId,
                'source' => PersonnageBonusSource::MANUEL->value,
            ]);
    }

    public function testLeScenaristeDonneUnBonusQuiSAppliqueAuPersonnage(): void
    {
        $client = static::createClient();
        [$personnageId, $bonusId] = $this->preparer();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        $this->donner($client, $personnageId, $bonusId);

        static::assertResponseRedirects('/personnage/' . $personnageId);
        $lignes = $this->lignesManuelles($personnageId);
        static::assertCount(1, $lignes);
        static::assertSame(Status::ACTIVE, $lignes[0]->getStatus());

        // Le bonus entre dans l'agrégat commun, donc dans les effets (renommée, fiche, enveloppe)
        $personnage = static::getContainer()->get(EntityManagerInterface::class)->find(Personnage::class, $personnageId);
        static::assertInstanceOf(Personnage::class, $personnage);
        $bonus = static::getContainer()->get(PersonnageRessourceService::class)->getAllBonus($personnage);
        static::assertTrue($bonus->containsKey($bonusId));

        $client->request('GET', '/personnage/' . $personnageId);
        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', self::TITRE);
        static::assertSelectorExists('a[href="/personnage/' . $personnageId . '/bonus/' . (int) $lignes[0]->getId() . '/delete"]');
    }

    public function testLeMemeBonusNEstPasDonneDeuxFois(): void
    {
        $client = static::createClient();
        [$personnageId, $bonusId] = $this->preparer();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        $this->donner($client, $personnageId, $bonusId);
        $this->donner($client, $personnageId, $bonusId);

        static::assertCount(1, $this->lignesManuelles($personnageId));
    }

    public function testUnJoueurNePeutPasDonnerDeBonus(): void
    {
        $client = static::createClient();
        [$personnageId] = $this->preparer();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $client->request('GET', '/personnage/' . $personnageId . '/bonus/add');

        static::assertResponseRedirects('/access_denied');
    }

    public function testLeScenaristeRetireLeBonus(): void
    {
        $client = static::createClient();
        [$personnageId, $bonusId] = $this->preparer();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->donner($client, $personnageId, $bonusId);
        $ligneId = (int) $this->lignesManuelles($personnageId)[0]->getId();

        $crawler = $client->request('GET', '/personnage/' . $personnageId . '/bonus/' . $ligneId . '/delete');
        static::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Supprimer')->form());

        static::assertCount(0, $this->lignesManuelles($personnageId));
        $personnage = static::getContainer()->get(EntityManagerInterface::class)->find(Personnage::class, $personnageId);
        static::assertInstanceOf(Personnage::class, $personnage);
        static::assertFalse(static::getContainer()->get(PersonnageRessourceService::class)->getAllBonus($personnage)->containsKey($bonusId));
    }

    public function testUnOrgaPeutDonnerUnBonus(): void
    {
        $client = static::createClient();
        [$personnageId, $bonusId] = $this->preparer();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));

        $this->donner($client, $personnageId, $bonusId);

        static::assertCount(1, $this->lignesManuelles($personnageId));
    }

    /** Une requête DELETE brute ne supprime rien sans passer par le formulaire de confirmation (jeton CSRF). */
    public function testUneRequeteDeleteBruteEstRefusee(): void
    {
        $client = static::createClient();
        [$personnageId, $bonusId] = $this->preparer();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->donner($client, $personnageId, $bonusId);
        $ligneId = (int) $this->lignesManuelles($personnageId)[0]->getId();

        $client->request('DELETE', '/personnage/' . $personnageId . '/bonus/' . $ligneId . '/delete');

        static::assertResponseStatusCodeSame(405);
        static::assertCount(1, $this->lignesManuelles($personnageId));
    }

    /** La route de retrait refuse une ligne d'une autre source (espèce) ou d'un autre personnage. */
    public function testLaRouteDeRetraitRefuseLesLignesQuiNeSontPasLesSiennes(): void
    {
        $client = static::createClient();
        [$personnageId, $bonusId] = $this->preparer();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $ligneEspece = (new PersonnageBonus())
            ->setPersonnage($em->find(Personnage::class, $personnageId))
            ->setBonus($em->find(Bonus::class, $bonusId))
            ->setSource(PersonnageBonusSource::ESPECE)
            ->setStatus(Status::ACTIVE)
            ->setCreationDate(new DateTime());
        $em->persist($ligneEspece);
        $em->flush();
        $autreId = (int) PersonnageFactory::createOne(['user' => UserFactory::createOne()])->getId();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->donner($client, $personnageId, $bonusId);
        $ligneManuelleId = (int) $this->lignesManuelles($personnageId)[0]->getId();

        $client->request('GET', '/personnage/' . $personnageId . '/bonus/' . (int) $ligneEspece->getId() . '/delete');
        static::assertResponseStatusCodeSame(404);

        $client->request('GET', '/personnage/' . $autreId . '/bonus/' . $ligneManuelleId . '/delete');
        static::assertResponseStatusCodeSame(404);
    }
}
