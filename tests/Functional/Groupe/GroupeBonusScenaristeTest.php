<?php

declare(strict_types=1);

namespace App\Tests\Functional\Groupe;

use App\Entity\Bonus;
use App\Entity\Groupe;
use App\Entity\GroupeBonus;
use App\Entity\GroupeGn;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Enum\BonusPeriode;
use App\Enum\BonusType;
use App\Service\PersonnageRessourceService;
use App\Tests\Factory\BonusFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Un scénariste donne un bonus à un groupe : il s'applique aux membres, et se retire sans toucher au groupe ni au bonus.
 *
 * DAMA bundle annule chaque test.
 */
#[Group('functional')]
class GroupeBonusScenaristeTest extends WebTestCase
{
    private const string TITRE = 'Bonus-Groupe-Scenariste';

    /**
     * Groupe avec un membre (participation dans un GroupeGn du groupe) et un bonus du catalogue.
     *
     * @return array{0: int, 1: int, 2: int} identifiants du groupe, du membre et du bonus
     */
    private function preparer(): array
    {
        EspeceFactory::createOne(['nom' => 'Humain']);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = UserFactory::createOne();
        $membre = PersonnageFactory::createOne(['user' => $user]);
        $groupe = GroupeFactory::createOne();
        $groupeGn = (new GroupeGn())
            ->setGn(GnFactory::createOne(['dateDebut' => new DateTime('2020-01-01')]))
            ->setGroupe($groupe);
        $em->persist($groupeGn);
        $em->persist(
            (new Participant())
                ->setGn($groupeGn->getGn())
                ->setUser($user)
                ->setPersonnage($membre)
                ->setGroupeGn($groupeGn),
        );
        $em->flush();
        $bonus = BonusFactory::createOne([
            'titre' => self::TITRE,
            'type' => BonusType::RENOMME->value,
            'periode' => BonusPeriode::CONSTANT->value,
            'valeur' => 1,
        ]);
        $em->clear();

        return [(int) $groupe->getId(), (int) $membre->getId(), (int) $bonus->getId()];
    }

    private function donner(KernelBrowser $client, int $groupeId, int $bonusId): void
    {
        $crawler = $client->request('GET', '/groupe/' . $groupeId . '/bonus/add');
        static::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Donner le bonus')->form();
        $form['form[bonus]'] = (string) $bonusId;
        $client->submit($form);
    }

    /**
     * @return list<GroupeBonus>
     */
    private function lignes(int $groupeId): array
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(GroupeBonus::class)->findBy(['groupe' => $groupeId]);
    }

    private function membreALeBonus(int $membreId, int $bonusId): bool
    {
        $personnage = static::getContainer()->get(EntityManagerInterface::class)->find(Personnage::class, $membreId);
        static::assertInstanceOf(Personnage::class, $personnage);

        return static::getContainer()->get(PersonnageRessourceService::class)->getAllBonus($personnage)->containsKey($bonusId);
    }

    public function testLeScenaristeDonneUnBonusQuiSAppliqueAuxMembres(): void
    {
        $client = static::createClient();
        [$groupeId, $membreId, $bonusId] = $this->preparer();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        $this->donner($client, $groupeId, $bonusId);
        $this->donner($client, $groupeId, $bonusId);

        static::assertResponseRedirects('/groupe/' . $groupeId);
        $lignes = $this->lignes($groupeId);
        static::assertCount(1, $lignes, 'Le même bonus ne doit pas être donné deux fois.');
        static::assertTrue($this->membreALeBonus($membreId, $bonusId));

        $client->request('GET', '/groupe/' . $groupeId);
        static::assertResponseIsSuccessful();
        static::assertSelectorExists('a[href="/groupe/' . $groupeId . '/bonus/' . (int) $lignes[0]->getId() . '/delete"]');
    }

    public function testSeulUnScenaristePeutDonnerOuRetirerUnBonusDeGroupe(): void
    {
        $client = static::createClient();
        [$groupeId, , $bonusId] = $this->preparer();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->donner($client, $groupeId, $bonusId);
        $ligneId = (int) $this->lignes($groupeId)[0]->getId();

        foreach (['ROLE_USER', 'ROLE_ORGA'] as $role) {
            $client->loginUser(UserFactory::createOne(['roles' => [$role]]));
            $client->request('GET', '/groupe/' . $groupeId . '/bonus/add');
            static::assertResponseRedirects('/access_denied', null, $role);
            $client->request('GET', '/groupe/' . $groupeId . '/bonus/' . $ligneId . '/delete');
            static::assertResponseRedirects('/access_denied', null, $role);
        }
    }

    public function testLeRetraitGardeLeGroupeEtLeBonusEtLeRetireAuxMembres(): void
    {
        $client = static::createClient();
        [$groupeId, $membreId, $bonusId] = $this->preparer();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->donner($client, $groupeId, $bonusId);
        $ligneId = (int) $this->lignes($groupeId)[0]->getId();

        $crawler = $client->request('GET', '/groupe/' . $groupeId . '/bonus/' . $ligneId . '/delete');
        static::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Supprimer')->form());

        static::assertCount(0, $this->lignes($groupeId));
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertNotNull($em->find(Groupe::class, $groupeId));
        static::assertNotNull($em->find(Bonus::class, $bonusId));
        static::assertFalse($this->membreALeBonus($membreId, $bonusId));
    }

    public function testLaRouteDeRetraitRefuseLaLigneDUnAutreGroupeEtLaRequeteDelete(): void
    {
        $client = static::createClient();
        [$groupeId, , $bonusId] = $this->preparer();
        $autreId = (int) GroupeFactory::createOne()->getId();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->donner($client, $groupeId, $bonusId);
        $ligneId = (int) $this->lignes($groupeId)[0]->getId();

        $client->request('GET', '/groupe/' . $autreId . '/bonus/' . $ligneId . '/delete');
        static::assertResponseStatusCodeSame(404);

        $client->request('DELETE', '/groupe/' . $groupeId . '/bonus/' . $ligneId . '/delete');
        static::assertResponseStatusCodeSame(405);
        static::assertCount(1, $this->lignes($groupeId));
    }
}
