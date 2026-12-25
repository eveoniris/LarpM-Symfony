<?php

declare(strict_types=1);

namespace App\Tests\Functional\Groupe;

use App\Entity\Bonus;
use App\Entity\Groupe;
use App\Entity\GroupeBonus;
use App\Enum\BonusType;
use App\Enum\Status;
use App\Tests\Factory\BonusFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Un objet généré par un bonus n'existe pas en base : il s'affiche dans l'enveloppe, sans lien vers sa fiche.
 *
 * DAMA bundle wraps each test in a DB transaction and rolls back automatically.
 */
#[Group('functional')]
class GroupeEnveloppeObjetGenereTest extends WebTestCase
{
    public function testLEnveloppeAfficheUnObjetGenereSansLien(): void
    {
        $client = static::createClient();

        $gn = GnFactory::createOne(['actif' => true]);
        $groupe = GroupeFactory::createOne();
        GroupeGnFactory::createOne(['groupe' => $groupe, 'gn' => $gn]);
        $bonus = BonusFactory::createOne([
            'type' => BonusType::ITEM->value,
            'json_data' => ['items' => ['id' => 999_999, 'label' => 'Dague générée', 'numero' => 42]],
        ]);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist(
            (new GroupeBonus())
                ->setGroupe($em->find(Groupe::class, $groupe->getId()))
                ->setBonus($em->find(Bonus::class, $bonus->getId()))
                ->setStatus(Status::ACTIVE)
                ->setCreationDate(new DateTime()),
        );
        $em->flush();
        $user = UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_WARGAME']]);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/groupe/' . $groupe->getId() . '/detail/enveloppe');

        static::assertResponseIsSuccessful();
        static::assertStringContainsString('Dague générée', (string) $client->getResponse()->getContent());
        static::assertCount(0, $crawler->filter('li a:contains("Dague générée")'));
    }
}
