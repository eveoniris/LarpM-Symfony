<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Entity\Personnage;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Suppression d'un personnage ayant une chronologie (issue #252) : la FK personnages_chronologie.personnage_id
 * est en RESTRICT, toutes les lignes doivent disparaître avant le personnage, quel que soit leur discriminant.
 */
#[Group('functional')]
class PersonnageSuppressionTest extends WebTestCase
{
    public function testSupprimerUnPersonnageAvecChronologie(): void
    {
        $client = static::createClient();
        $personnageId = $this->preparerPersonnageAvecChronologie();

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $crawler = $client->request('GET', '/personnage/' . $personnageId . '/delete');
        static::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Supprimer')->form());

        static::assertResponseRedirects();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        static::assertNull($em->find(Personnage::class, $personnageId));
        static::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM personnages_chronologie WHERE personnage_id = ?', [$personnageId]));
    }

    public function testUnJoueurNePeutPasSupprimerUnPersonnage(): void
    {
        $client = static::createClient();
        $personnageId = $this->preparerPersonnageAvecChronologie();

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/personnage/' . $personnageId . '/delete');

        static::assertResponseRedirects('/access_denied');
    }

    /**
     * Une ligne « extended » (cas courant) et une ligne de discriminant historique, invisible de la collection ORM.
     */
    private function preparerPersonnageAvecChronologie(): int
    {
        $personnage = PersonnageFactory::createOne();
        $personnageId = (int) $personnage->getId();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $em->getConnection();
        $connection->insert('personnages_chronologie', ['personnage_id' => $personnageId, 'evenement' => 'Naissance', 'annee' => 1000, 'discr' => 'extended']);
        $connection->insert('personnages_chronologie', ['personnage_id' => $personnageId, 'evenement' => 'Ancien', 'annee' => 1010, 'discr' => 'base']);
        $em->flush();
        $em->clear();

        return $personnageId;
    }
}
