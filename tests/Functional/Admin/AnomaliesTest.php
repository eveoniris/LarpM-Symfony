<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Enum\AnomalieType;
use App\Service\AnomalieService;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Page /anomalies : réservée à l'admin, à l'équipe règle et aux scénaristes ; liste les anomalies enregistrées.
 */
#[Group('functional')]
final class AnomaliesTest extends WebTestCase
{
    public function testAnonymeEstRedirige(): void
    {
        $client = static::createClient();
        $client->request('GET', '/anomalies');

        static::assertResponseRedirects();
    }

    public function testJoueurEtOrgaSontRefuses(): void
    {
        $client = static::createClient();
        foreach (['ROLE_USER', 'ROLE_ORGA'] as $role) {
            $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER', $role]]));
            $client->request('GET', '/anomalies');
            static::assertResponseRedirects('/access_denied', message: $role . ' ne doit pas voir les anomalies.');
        }
    }

    public function testRegleEtScenaristeVoientLaPageFiltree(): void
    {
        $client = static::createClient();
        $personnage = PersonnageFactory::createOne(['xp' => -4, 'nom' => 'Conan le test']);
        $service = static::getContainer()->get(AnomalieService::class);
        $service->enregistrer($service->calculer([(int) $personnage->getId()]), [(int) $personnage->getId()]);

        foreach (['ROLE_REGLE', 'ROLE_SCENARISTE'] as $role) {
            $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER', $role]]));
            $client->request('GET', '/anomalies', ['code' => AnomalieType::XP_NEGATIVE->value]);

            static::assertResponseIsSuccessful();
            static::assertSelectorTextContains('tbody', 'Conan le test');
            static::assertSelectorTextContains('tbody', 'XP négative');
        }
    }
}
