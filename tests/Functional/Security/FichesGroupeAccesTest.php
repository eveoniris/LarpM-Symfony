<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\Background;
use App\Entity\Debriefing;
use App\Entity\Gn;
use App\Entity\Groupe;
use App\Entity\User;
use App\Enum\VisibilityType;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Background et debriefing d'un groupe : les pages de détail ne portent pas de rôle, l'accès est contrôlé dans l'action
 * (membre ou responsable du groupe, ou scénariste) puis par la visibilité de l'élément. Le reste est réservé aux scénaristes.
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
final class FichesGroupeAccesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Gn $gn;
    private Groupe $groupe;
    private User $auteur;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->gn = GnFactory::createOne();
        $this->groupe = GroupeFactory::createOne();
        $this->auteur = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
    }

    /** @return iterable<string, array{string}> */
    public static function fiches(): iterable
    {
        yield 'background' => ['background'];
        yield 'debriefing' => ['debriefing'];
    }

    #[DataProvider('fiches')]
    public function testUnAnonymeEstRefuse(string $type): void
    {
        $id = $this->fiche($type, VisibilityType::PUBLIC);

        $this->client->request('GET', '/' . $type . '/' . $id);

        static::assertResponseRedirects('/access_denied');
    }

    #[DataProvider('fiches')]
    public function testUnJoueurHorsDuGroupeEstRefuseMemeSiLaFicheEstPublique(string $type): void
    {
        $id = $this->fiche($type, VisibilityType::PUBLIC);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', '/' . $type . '/' . $id);

        $this->assertRefuse();
    }

    #[DataProvider('fiches')]
    public function testUnMembreDuGroupeVoitUneFichePublique(string $type): void
    {
        $id = $this->fiche($type, VisibilityType::PUBLIC);

        $this->client->loginUser($this->membre());
        $this->client->request('GET', '/' . $type . '/' . $id);

        static::assertResponseIsSuccessful();
    }

    #[DataProvider('fiches')]
    public function testUnMembreDuGroupeNeVoitPasUneFicheReserveeAuxScenaristes(string $type): void
    {
        $id = $this->fiche($type, VisibilityType::PRIVATE);

        $this->client->loginUser($this->membre());
        $this->client->request('GET', '/' . $type . '/' . $id);

        $this->assertRefuse();
    }

    #[DataProvider('fiches')]
    public function testUnMembreDuGroupeNeVoitPasLaFicheReserveeASonAuteur(string $type): void
    {
        $id = $this->fiche($type, VisibilityType::AUTHOR);

        $this->client->loginUser($this->membre());
        $this->client->request('GET', '/' . $type . '/' . $id);

        $this->assertRefuse();
    }

    #[DataProvider('fiches')]
    public function testLAuteurMembreDuGroupeVoitSaFicheReserveeALAuteur(string $type): void
    {
        $membre = $this->membre();
        $id = $this->fiche($type, VisibilityType::AUTHOR, $membre);

        $this->client->loginUser($membre);
        $this->client->request('GET', '/' . $type . '/' . $id);

        static::assertResponseIsSuccessful();
    }

    #[DataProvider('fiches')]
    public function testUnMembreAvecPersonnageVoitUneFicheReserveeAuxMembres(string $type): void
    {
        $id = $this->fiche($type, VisibilityType::GROUPE_MEMBER);

        $this->client->loginUser($this->membre(avecPersonnage: true));
        $this->client->request('GET', '/' . $type . '/' . $id);

        static::assertResponseIsSuccessful();
    }

    /** Responsable désigné sur le groupe, sans inscription au GN. */
    #[DataProvider('fiches')]
    public function testLeResponsableDuGroupeVoitUneFichePublique(string $type): void
    {
        $id = $this->fiche($type, VisibilityType::PUBLIC);
        $responsable = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        GroupeGnFactory::createOne(['gn' => $this->gn, 'groupe' => $this->groupe]);
        $this->groupe->setUserRelatedByResponsableId($responsable);
        $this->em->flush();

        $this->client->loginUser($responsable);
        $this->client->request('GET', '/' . $type . '/' . $id);

        static::assertResponseIsSuccessful();
    }

    #[DataProvider('fiches')]
    public function testUnScenaristeVoitUneFicheReserveeAuxScenaristes(string $type): void
    {
        $id = $this->fiche($type, VisibilityType::PRIVATE);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', '/' . $type . '/' . $id);

        static::assertResponseIsSuccessful();
    }

    public function testLeDocumentDUnDebriefingEstRefuseHorsDuGroupe(): void
    {
        $id = $this->fiche('debriefing', VisibilityType::PUBLIC);

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', '/debriefing/' . $id . '/document');

        $this->assertRefuse();
    }

    public function testLeDocumentDUnDebriefingReserveAuxScenaristesEstRefuseAuMembre(): void
    {
        $id = $this->fiche('debriefing', VisibilityType::PRIVATE);

        $this->client->loginUser($this->membre());
        $this->client->request('GET', '/debriefing/' . $id . '/document');

        $this->assertRefuse();
    }

    /** @return iterable<string, array{string}> */
    public static function actionsDeScenariste(): iterable
    {
        yield 'liste des backgrounds' => ['/background'];
        yield 'impression des backgrounds' => ['/background/print'];
        yield 'impression des backgrounds de personnage' => ['/background/personnage/print'];
        yield 'ajout de background' => ['/background/groupe/{groupe}/add'];
        yield 'modification de background' => ['/background/{background}/update'];
        yield 'suppression de background' => ['/background/{background}/delete'];
        yield 'liste des debriefings' => ['/debriefing'];
        yield 'ajout de debriefing' => ['/debriefing/add'];
        yield 'modification de debriefing' => ['/debriefing/{debriefing}/update'];
        yield 'suppression de debriefing' => ['/debriefing/{debriefing}/delete'];
    }

    /** Même un membre du groupe n'accède pas aux actions d'écriture ni aux listes globales. */
    #[DataProvider('actionsDeScenariste')]
    public function testLesActionsDeScenaristeSontRefuseesAuMembre(string $url): void
    {
        $url = strtr($url, [
            '{groupe}' => (string) $this->groupe->getId(),
            '{background}' => (string) $this->fiche('background', VisibilityType::PUBLIC),
            '{debriefing}' => (string) $this->fiche('debriefing', VisibilityType::PUBLIC),
        ]);

        $this->client->loginUser($this->membre());
        $this->client->request('GET', $url);

        $this->assertRefuse();
    }

    /** @return iterable<string, array{string}> */
    public static function impressions(): iterable
    {
        yield 'backgrounds de groupe' => ['/background/print'];
        yield 'backgrounds de personnage' => ['/background/personnage/print'];
    }

    /** La route du détail (/background/{id}) ne capture plus /background/print. */
    #[DataProvider('impressions')]
    public function testLeScenaristeImprimeLesBackgroundsDuGnActif(string $url): void
    {
        $this->gn->setActif(true);
        $this->em->flush();

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', $url);

        static::assertResponseIsSuccessful();
    }

    /** Sans GN actif, l'impression renvoie à la liste avec un message au lieu d'interrompre PHP. */
    #[DataProvider('impressions')]
    public function testSansGnActifLImpressionRenvoieALaListe(string $url): void
    {
        $this->em->getConnection()->executeStatement('UPDATE gn SET actif = 0');

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', $url);

        static::assertResponseRedirects('/background');
        $this->client->followRedirect();
        static::assertSelectorTextContains('body', 'Aucun GN actif');
    }

    private function fiche(string $type, VisibilityType $visibilite, ?User $auteur = null): int
    {
        $fiche = 'background' === $type ? new Background() : new Debriefing();
        $fiche->setTitre('Fiche ' . $visibilite->value);
        $fiche->setText('Texte');
        $fiche->setVisibility($visibilite);
        $fiche->setGroupe($this->groupe);
        $fiche->setGn($this->gn);
        $fiche->setUser($auteur ?? $this->auteur);
        $this->em->persist($fiche);
        $this->em->flush();

        return (int) $fiche->getId();
    }

    /** Joueur inscrit au GN dans le groupe. */
    private function membre(bool $avecPersonnage = false): User
    {
        $user = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $groupeGn = GroupeGnFactory::createOne(['gn' => $this->gn, 'groupe' => $this->groupe]);
        ParticipantFactory::createOne([
            'gn' => $this->gn,
            'user' => $user,
            'groupeGn' => $groupeGn,
            'personnage' => $avecPersonnage ? PersonnageFactory::createOne(['user' => $user]) : null,
        ]);

        return $user;
    }

    /** Refus par l'action : redirection vers la page d'accès refusé (trace no_access), comme pour toute AccessDeniedException. */
    private function assertRefuse(): void
    {
        static::assertResponseRedirects('/access_denied');
    }
}
