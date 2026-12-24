<?php

declare(strict_types=1);

namespace App\Tests\Functional\Territoire;

use App\Entity\Chronologie;
use App\Entity\Territoire;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Le paramètre « event » désigne un évènement du territoire de l'adresse, jamais une donnée brute.
 */
#[Group('functional')]
final class TerritoireEvenementTest extends WebTestCase
{
    public function testAjoutIgnoreUnParametreEvent(): void
    {
        $client = $this->connecte();
        $territoire = TerritoireFactory::createOne();

        $client->request('GET', '/territoire/' . $territoire->getId() . '/eventAdd?event=abc');

        static::assertResponseIsSuccessful();
    }

    public function testModificationDUnEvenementDuTerritoire(): void
    {
        $client = $this->connecte();
        $territoire = TerritoireFactory::createOne();
        $event = $this->evenement($territoire);

        $client->request('GET', '/territoire/' . $territoire->getId() . '/eventUpdate?event=' . $event->getId());

        static::assertResponseIsSuccessful();
    }

    public function testUnEvenementDUnAutreTerritoireEstIntrouvable(): void
    {
        $client = $this->connecte();
        $event = $this->evenement(TerritoireFactory::createOne());
        $autre = TerritoireFactory::createOne();

        $client->request('GET', '/territoire/' . $autre->getId() . '/eventUpdate?event=' . $event->getId());

        static::assertResponseStatusCodeSame(404);
    }

    public function testSansEvenementLaModificationEstIntrouvable(): void
    {
        $client = $this->connecte();
        $territoire = TerritoireFactory::createOne();

        $client->request('GET', '/territoire/' . $territoire->getId() . '/eventUpdate');

        static::assertResponseStatusCodeSame(404);
    }

    private function connecte(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        return $client;
    }

    private function evenement(Territoire $territoire): Chronologie
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $event = (new Chronologie())
            ->setTerritoire($em->getReference(Territoire::class, $territoire->getId()))
            ->setDescription('Grande crue')
            ->setYear(1000);
        $em->persist($event);
        $em->flush();

        return $event;
    }
}
