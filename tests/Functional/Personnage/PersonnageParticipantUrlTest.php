<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Un participant désigné dans l'URL (?participant=) n'est retenu que s'il est une
 * participation du personnage de la route.
 */
#[Group('functional')]
class PersonnageParticipantUrlTest extends WebTestCase
{
    public function testLeParticipantDUnAutrePersonnageEstIgnore(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $this->competenceDisponible();

        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $personnage = PersonnageFactory::createOne(['user' => $user]);

        $gnEtranger = GnFactory::createOne(['label' => 'Session etrangere au personnage']);
        $autreUser = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $autreParticipant = ParticipantFactory::createOne([
            'user' => $autreUser,
            'gn' => $gnEtranger,
            'personnage' => PersonnageFactory::createOne(['user' => $autreUser]),
        ]);

        $client->loginUser($user);
        $client->request('GET', '/personnage/' . $personnage->getId() . '/competence/add?participant=' . $autreParticipant->getId());

        static::assertResponseIsSuccessful();
        static::assertStringNotContainsString('Session etrangere au personnage', (string) $client->getResponse()->getContent());
    }

    public function testLeParticipantDuPersonnageEstRetenu(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);
        $this->competenceDisponible();

        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $personnage = PersonnageFactory::createOne(['user' => $user]);
        $gn = GnFactory::createOne(['label' => 'Session du personnage']);
        $participant = ParticipantFactory::createOne(['user' => $user, 'gn' => $gn, 'personnage' => $personnage]);

        $client->loginUser($user);
        $client->request('GET', '/personnage/' . $personnage->getId() . '/competence/add?participant=' . $participant->getId());

        static::assertResponseIsSuccessful();
        static::assertStringContainsString('Session du personnage', (string) $client->getResponse()->getContent());
    }

    public function testSansCompetenceDisponibleRetourALAccueil(): void
    {
        $client = static::createClient();
        EspeceFactory::createOne(['nom' => 'Humain']);

        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $personnage = PersonnageFactory::createOne(['user' => $user]);

        $client->loginUser($user);
        $client->request('GET', '/personnage/' . $personnage->getId() . '/competence/add');

        static::assertResponseRedirects('/');
    }

    private function competenceDisponible(): void
    {
        $level = LevelFactory::createOne(['index' => 1, 'cout' => 5, 'cout_favori' => 3, 'cout_meconu' => 8]);
        CompetenceFactory::createOne(['competenceFamily' => CompetenceFamilyFactory::createOne(), 'level' => $level]);
    }
}
