<?php

declare(strict_types=1);

namespace App\Tests\Functional\Statistique;

use App\Entity\ParticipantHasRestauration;
use App\Entity\Restauration;
use App\Service\Statistique\Logistique;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Page /statistique/logistique (issue 272, lot 1 : G7).
 */
#[Group('functional')]
class StatistiqueLogistiqueTest extends WebTestCase
{
    public function testCouchageEtRestaurationEnTotaux(): void
    {
        $client = static::createClient();
        $gn = GnFactory::createOne(['actif' => true, 'date_debut' => new \DateTime('+1 month'), 'date_fin' => new \DateTime('+1 month')]);
        $aide = BilletFactory::createOne(['gn' => $gn, 'compteDansPlaces' => false]);

        $gourmand = ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::createOne(), 'couchage' => 'RP']);
        ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::createOne(), 'couchage' => 'RP']);
        ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::createOne()]);
        ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::createOne(), 'couchage' => 'HSJ', 'billet' => $aide]);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $auberge = (new Restauration())
            ->setLabel('Auberge du Gué')
            ->setDescription('Menu');
        $em->persist($auberge);
        foreach (['+1 month', '+1 month +1 day'] as $date) {
            $em->persist(
                (new ParticipantHasRestauration())
                    ->setDate(new \DateTime($date))
                    ->setParticipant($gourmand)
                    ->setRestauration($auberge),
            );
        }
        $em->flush();

        $tableaux = static::getContainer()->get(Logistique::class)->tableaux([$gn]);

        $couchage = array_column($tableaux['couchage']->lignes, 1, 0);
        ksort($couchage);
        static::assertSame(['Non renseigné' => 1, 'Sur son camp' => 2], $couchage);

        $restauration = array_column($tableaux['restauration']->lignes, 1, 0);
        ksort($restauration);
        static::assertSame(['Auberge du Gué' => 1, 'Aucune restauration choisie' => 2], $restauration);

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_STOCK']]));
        $client->request('GET', '/statistique/logistique/export/couchage.csv');
        static::assertResponseIsSuccessful();
    }
}
