<?php

declare(strict_types=1);

namespace App\Tests\Functional\Participant;

use App\Tests\Support\NonNull;
use App\Entity\Background;
use App\Entity\Gn;
use App\Entity\Groupe;
use App\Entity\Participant;
use App\Entity\User;
use App\Enum\VisibilityType;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Consultation en lecture seule d'une ancienne participation (issue #22) : seul le joueur concerné (ou l'équipe)
 * y accède, et elle ne montre que ce qui concernait son groupe lors de CE jeu.
 *
 * DAMA enveloppe chaque test dans une transaction annulée automatiquement.
 */
#[Group('functional')]
class ParticipationArchiveTest extends WebTestCase
{
    use NonNull;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $joueur;
    private Gn $gnAncien;
    private Gn $gnRecent;
    private Groupe $groupeAncien;
    private Groupe $groupeActuel;
    private Participant $participationAncienne;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->gnAncien = GnFactory::createOne(['label' => 'GN Ancien', 'date_fin' => new \DateTime('-2 years')]);
        $this->gnRecent = GnFactory::createOne(['label' => 'GN Recent', 'date_fin' => new \DateTime('-1 month')]);
        $this->groupeAncien = GroupeFactory::createOne(['nom' => 'Groupe de l epoque']);
        $this->groupeActuel = GroupeFactory::createOne(['nom' => 'Groupe actuel']);

        $this->joueur = UserFactory::createOne(['roles' => ['ROLE_USER'], 'username' => 'joueur_pj']);
        $sessionAncienne = GroupeGnFactory::createOne(['gn' => $this->gnAncien, 'groupe' => $this->groupeAncien]);
        $sessionActuelle = GroupeGnFactory::createOne(['gn' => $this->gnRecent, 'groupe' => $this->groupeActuel]);

        $this->participationAncienne = ParticipantFactory::createOne([
            'gn' => $this->gnAncien,
            'user' => $this->joueur,
            'groupeGn' => $sessionAncienne,
            'personnage' => PersonnageFactory::createOne(['user' => $this->joueur, 'nom' => 'Perso Ancien']),
        ]);
        ParticipantFactory::createOne([
            'gn' => $this->gnRecent,
            'user' => $this->joueur,
            'groupeGn' => $sessionActuelle,
            'personnage' => PersonnageFactory::createOne(['user' => $this->joueur, 'nom' => 'Perso Recent']),
        ]);

        // Un coéquipier de l'époque et un membre du seul groupe actuel
        ParticipantFactory::createOne([
            'gn' => $this->gnAncien,
            'user' => UserFactory::createOne(['username' => 'coequipier_epoque']),
            'groupeGn' => $sessionAncienne,
        ]);
        ParticipantFactory::createOne([
            'gn' => $this->gnRecent,
            'user' => UserFactory::createOne(['username' => 'membre_actuel']),
            'groupeGn' => $sessionActuelle,
        ]);

        $this->background('Fiche membres ancien', VisibilityType::GROUPE_MEMBER, $this->gnAncien, $this->groupeAncien);
        $this->background('Fiche privee ancien', VisibilityType::PRIVATE, $this->gnAncien, $this->groupeAncien);
        $this->background('Fiche autre jeu', VisibilityType::PUBLIC, $this->gnRecent, $this->groupeAncien);

        $this->em->flush();
        $this->em->clear();
    }

    private function joueur(): User
    {
        return self::nonNull($this->em->getRepository(User::class)->find($this->joueur->getId()));
    }

    private function url(): string
    {
        return '/participant/' . $this->participationAncienne->getId() . '/archive';
    }

    public function testLeProprietaireVoitSonAncienneParticipation(): void
    {
        $this->client->loginUser($this->joueur());
        $this->client->request('GET', $this->url());

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'Groupe de l epoque');
        static::assertSelectorTextContains('body', 'Perso Ancien');
    }

    public function testSeulsLesMembresDuGroupeDeLEpoqueSontMontres(): void
    {
        $this->client->loginUser($this->joueur());
        $this->client->request('GET', $this->url());

        $texte = $this->client->getCrawler()->filter('body')->text();
        static::assertStringContainsString('coequipier_epoque', $texte);
        static::assertStringNotContainsString('membre_actuel', $texte);
        static::assertStringNotContainsString('Groupe actuel', $texte);
    }

    public function testSeulsLesBackgroundsVisiblesDeCeJeuSontMontres(): void
    {
        $this->client->loginUser($this->joueur());
        $this->client->request('GET', $this->url());

        $texte = $this->client->getCrawler()->filter('body')->text();
        static::assertStringContainsString('Fiche membres ancien', $texte);
        static::assertStringNotContainsString('Fiche privee ancien', $texte);
        static::assertStringNotContainsString('Fiche autre jeu', $texte);
    }

    public function testUnAutreJoueurEstRefuse(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', $this->url());

        static::assertResponseRedirects('/access_denied');
    }

    public function testUnMembreDuGroupeActuelMaisPasDeLEpoqueEstRefuse(): void
    {
        $membreActuel = $this->em->getRepository(User::class)->findOneBy(['username' => 'membre_actuel']);

        $this->client->loginUser(self::nonNull($membreActuel));
        $this->client->request('GET', $this->url());

        static::assertResponseRedirects('/access_denied');
    }

    public function testLEquipeOrgaPeutConsulter(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));
        $this->client->request('GET', $this->url());

        static::assertResponseIsSuccessful();
    }

    public function testLaPageEstEnLectureSeule(): void
    {
        $this->client->loginUser($this->joueur());
        $crawler = $this->client->request('GET', $this->url());

        static::assertResponseIsSuccessful();
        static::assertCount(0, $crawler->filter('.well form, .well .btn'));

        // Les méthodes d'écriture ne sont pas routées
        $this->client->request('POST', $this->url());
        static::assertResponseStatusCodeSame(405);
    }

    public function testUnJeuNonTermineRenvoieVersLaPageDeParticipation(): void
    {
        $gn = GnFactory::createOne(['date_fin' => new \DateTime('+1 month')]);
        $participant = ParticipantFactory::createOne(['gn' => $gn, 'user' => $this->joueur()]);
        $this->em->flush();

        $this->client->loginUser($this->joueur());
        $this->client->request('GET', '/participant/' . $participant->getId() . '/archive');

        static::assertResponseRedirects('/participant/' . $participant->getId() . '/index');
    }

    public function testLaListeDesParticipationsOffreLEntreeVersLArchive(): void
    {
        $this->client->loginUser($this->joueur());
        $this->client->request('GET', '/');

        static::assertResponseIsSuccessful();
        static::assertSelectorExists('a[href="' . $this->url() . '"]');
        static::assertSelectorNotExists('a[href*="/groupe/join"], a[href*="/personnageNew"], a[href*="/personnageOld"]');
    }

    public function testUnJeuSansDateDeFinNEstPasTermine(): void
    {
        $gn = GnFactory::createOne(['date_fin' => null]);
        $participant = ParticipantFactory::createOne(['gn' => $gn, 'user' => $this->joueur()]);
        $this->em->flush();

        $this->client->loginUser($this->joueur());
        $this->client->request('GET', '/participant/' . $participant->getId() . '/archive');
        static::assertResponseRedirects('/participant/' . $participant->getId() . '/index');

        $this->client->request('GET', '/');
        static::assertSelectorExists('a[href*="/participant/' . $participant->getId() . '/groupe/join"]');
        static::assertSelectorNotExists('a[href="/participant/' . $participant->getId() . '/archive"]');
    }

    public function testLeScenaristeConsulteLArchive(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', $this->url());

        static::assertResponseIsSuccessful();
    }

    public function testLaListeNeLiePasVersLaPageDuGroupePourUnJeuTermine(): void
    {
        $this->client->loginUser($this->joueur());
        $this->client->request('GET', '/');

        static::assertResponseIsSuccessful();
        static::assertSelectorNotExists('.well a[href*="/groupe/"]');
        static::assertSelectorNotExists('.well a[href*="/billetterie"]');
    }

    private function background(string $titre, VisibilityType $visibilite, Gn $gn, Groupe $groupe): void
    {
        $fiche = new Background();
        $fiche->setTitre($titre);
        $fiche->setText('Texte ' . $titre);
        $fiche->setVisibility($visibilite);
        $fiche->setGroupe($groupe);
        $fiche->setGn($gn);
        $fiche->setUser(UserFactory::createOne());
        $this->em->persist($fiche);
    }
}
