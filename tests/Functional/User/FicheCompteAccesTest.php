<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Tests\Support\NonNull;
use App\Entity\User;
use App\Entity\LogAction;
use App\Entity\PersonnagesReligions;
use App\Enum\LogActionType;
use App\Security\AccesRefuseJournal;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\ReligionFactory;
use App\Tests\Factory\ReligionLevelFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Droits sur la fiche d'un compte (/user/{id}).
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
class FicheCompteAccesTest extends WebTestCase
{
    use NonNull;

    public function testChacunOuvreSaFiche(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $client->loginUser($joueur);

        foreach (['/user/' . $joueur->getId(), '/self'] as $url) {
            $client->request('GET', $url);

            static::assertResponseIsSuccessful();
            static::assertSelectorTextContains('.well', 'Date d\'enregistrement');
        }
    }

    /** @return iterable<string, array{string, int}> */
    public static function accesParRole(): iterable
    {
        foreach (['ROLE_ORGA', 'ROLE_ADMIN', 'ROLE_SCENARISTE', 'ROLE_GESTION'] as $role) {
            yield $role => [$role, 200];
        }

        yield 'ROLE_REGLE' => ['ROLE_REGLE', 404];
    }

    #[DataProvider('accesParRole')]
    public function testFicheDAutruiSelonLeRole(string $role, int $statut): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $client->request('GET', '/user/' . $joueur->getId());

        static::assertResponseStatusCodeSame($statut);
        if (200 === $statut) {
            static::assertSelectorTextContains('.well', 'Date d\'enregistrement');
        }
    }

    public function testRefusEnPageIntrouvableEtJournalise(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $autre = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $url = '/user/' . $joueur->getId();
        $client->loginUser($autre);

        $client->request('GET', $url);

        static::assertResponseStatusCodeSame(404);
        $fichier = static::getContainer()->getParameter('kernel.logs_dir') . '/' . AccesRefuseJournal::FILE_NAME;
        static::assertStringContainsString($url, (string) file_get_contents($fichier));
        $logs = static::getContainer()
            ->get(EntityManagerInterface::class)
            ->getRepository(LogAction::class)
            ->findBy(['type' => LogActionType::NO_ACCESS->value]);
        static::assertCount(1, $logs);
        static::assertSame($autre->getId(), self::nonNull($logs[0]->getUser())->getId());
    }

    public function testMemeGroupeNeDonnePasAcces(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $coequipier = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $gn = GnFactory::createOne();
        $groupeGn = GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => GroupeFactory::createOne()]);
        ParticipantFactory::createOne(['user' => $joueur, 'gn' => $gn, 'groupeGn' => $groupeGn]);
        ParticipantFactory::createOne(['user' => $coequipier, 'gn' => $gn, 'groupeGn' => $groupeGn]);
        $client->loginUser($coequipier);

        $client->request('GET', '/user/' . $joueur->getId());

        static::assertResponseStatusCodeSame(404);
    }

    public function testJoueurNeVoitQueLeContactDuScenaristeDeSonGroupe(): void
    {
        $client = static::createClient();
        $scenariste = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $gn = GnFactory::createOne();
        $groupe = GroupeFactory::createOne(['userRelatedByScenaristeId' => $scenariste]);
        $groupeGn = GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe]);
        ParticipantFactory::createOne(['user' => $joueur, 'gn' => $gn, 'groupeGn' => $groupeGn]);

        $this->assertVueContact($client, $joueur, $scenariste);
    }

    public function testJoueurNeVoitQueLeContactDuScenaristeDeSonPersonnage(): void
    {
        $client = static::createClient();
        $scenariste = UserFactory::createOne(['roles' => ['ROLE_ORGA']]);
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        PersonnageFactory::createOne(['user' => $joueur, 'scenariste' => $scenariste]);

        $this->assertVueContact($client, $joueur, $scenariste);
    }

    public function testJoueurNonSuiviNOuvrePasLaFicheDUnScenariste(): void
    {
        $client = static::createClient();
        $scenariste = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
        PersonnageFactory::createOne(['scenariste' => $scenariste]);
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $client->request('GET', '/user/' . $scenariste->getId());

        static::assertResponseStatusCodeSame(404);
    }

    public function testJoueurSuiviGardeLeLienVersSonScenaristeSurSonPersonnage(): void
    {
        $client = static::createClient();
        // La fiche de personnage a besoin de l'espèce par défaut.
        EspeceFactory::createOne(['nom' => 'Humain']);
        $scenariste = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $gn = GnFactory::createOne();
        $groupe = GroupeFactory::createOne(['userRelatedByScenaristeId' => $scenariste]);
        $groupeGn = GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe]);
        $personnage = PersonnageFactory::createOne(['user' => $joueur, 'groupe' => $groupe]);
        ParticipantFactory::createOne(['user' => $joueur, 'gn' => $gn, 'groupeGn' => $groupeGn, 'personnage' => $personnage]);
        $client->loginUser($joueur);

        $client->request('GET', '/personnage/' . $personnage->getId() . '/detail');

        static::assertResponseIsSuccessful();
        static::assertSelectorExists('a[href="/user/' . $scenariste->getId() . '"]');
    }

    public function testPageReligionSansLienVersLaFichePourLeRoleRegle(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $religion = ReligionFactory::createOne();
        $lien = new PersonnagesReligions();
        $lien->setPersonnage(PersonnageFactory::createOne(['user' => $joueur]));
        $lien->setReligion($religion);
        $lien->setReligionLevel(ReligionLevelFactory::createOne());
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($lien);
        $em->flush();
        // La page doit relire la religion, avec ses fidèles.
        $em->clear();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_REGLE']]));

        $client->request('GET', '/religion/' . $religion->getId() . '/perso');

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('table', $joueur->getUsername());
        static::assertSelectorNotExists('a[href="/user/' . $joueur->getId() . '"]');
    }

    /**
     * @param User $joueur
     * @param User $scenariste
     */
    private function assertVueContact(KernelBrowser $client, object $joueur, object $scenariste): void
    {
        $client->loginUser($joueur);

        $client->request('GET', '/user/' . $scenariste->getId());

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('.well', $scenariste->getUsername());
        static::assertSelectorExists('.well a[href^="/messagerie/new"], .well a[href*="?to="]');
        static::assertSelectorTextNotContains('.well', 'Date d\'enregistrement');
        static::assertSelectorTextNotContains('.well', $scenariste->getEmail());
        static::assertSelectorTextNotContains('.well', 'Participations');
    }
}
