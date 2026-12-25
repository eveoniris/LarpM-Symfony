<?php

declare(strict_types=1);

namespace App\Tests\Functional\Groupe;

use App\Entity\Debriefing;
use App\Entity\Groupe;
use App\Entity\User;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Bouton « Supprimer » de la modification d'un groupe.
 */
#[Group('functional')]
final class GroupeSuppressionTest extends WebTestCase
{
    public function testUnGroupeJamaisInscritEstSupprime(): void
    {
        $client = static::createClient();
        $id = GroupeFactory::createOne()->getId();

        $this->supprimer($client, (int) $id);

        static::assertResponseRedirects('/groupe');
        static::assertNull($this->groupe((int) $id));
    }

    public function testUnGroupeInscritAUnGnEstConserve(): void
    {
        $client = static::createClient();
        $groupe = GroupeFactory::createOne();
        GroupeGnFactory::createOne(['groupe' => $groupe, 'gn' => GnFactory::createOne()]);
        $id = (int) $groupe->getId();

        $this->supprimer($client, $id);

        static::assertResponseRedirects('/groupe/' . $id);
        static::assertNotNull($this->groupe($id));
    }

    public function testUnGroupeAvecUnDebriefingEstConserve(): void
    {
        $client = static::createClient();
        $id = (int) GroupeFactory::createOne()->getId();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $debriefing = (new Debriefing())
            ->setGroupe($em->getReference(Groupe::class, $id))
            ->setUser($em->getReference(User::class, UserFactory::createOne()->getId()))
            ->setTitre('Retour')
            ->setText('Texte');
        $debriefing->setCreationDate(new DateTime());
        $debriefing->setUpdateDate(new DateTime());
        $em->persist($debriefing);
        $em->flush();

        $this->supprimer($client, $id);

        static::assertResponseRedirects('/groupe/' . $id);
        static::assertNotNull($this->groupe($id));
    }

    private function supprimer(KernelBrowser $client, int $id): void
    {
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
        $crawler = $client->request('GET', '/groupe/update/' . $id);
        static::assertResponseIsSuccessful();

        $client->submit($crawler->selectButton('Supprimer')->form());
    }

    private function groupe(int $id): ?Groupe
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Groupe::class)->find($id);
    }
}
