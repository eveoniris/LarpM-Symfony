<?php

declare(strict_types=1);

namespace App\Tests\Functional\Territoire;

use App\Controller\NavireController;
use App\Entity\CarteSymbole;
use App\Entity\Construction;
use App\Entity\Fleuve;
use App\Entity\Gn;
use App\Entity\Groupe;
use App\Entity\GroupeGn;
use App\Entity\Navire;
use App\Entity\NavireOpus;
use App\Entity\Territoire;
use App\Entity\User;
use App\Entity\ZoneMaritime;
use App\Enum\CarteSymboleType;
use App\Enum\IconeConstruction;
use App\Enum\NavireEtat;
use App\Service\NavireService;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Territoire\Trait\JetonCarteTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Navires des groupes : placement par le scénariste, alias par le navigateur, numérotation propre à chaque opus.
 */
#[Group('functional')]
class NavireTest extends WebTestCase
{
    use JetonCarteTrait;

    private const string ADRESSE = '/world/magna-carta/navires';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function service(): NavireService
    {
        return static::getContainer()->get(NavireService::class);
    }

    private function connecter(string $role): string
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        return $this->jetonCarte($this->client, NavireController::JETON);
    }

    private function connecterJoueur(int $id): void
    {
        $joueur = $this->em()->find(User::class, $id);
        static::assertNotNull($joueur);
        $this->client->loginUser($joueur);
    }

    /** @return array<array-key, mixed> */
    private function reponse(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), associative: true, flags: \JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $champs */
    private function poster(string $suite, array $champs, int $statut = 200): void
    {
        $this->client->request('POST', self::ADRESSE . $suite, $champs);
        static::assertResponseStatusCodeSame($statut);
    }

    private function opus(string $debut, bool $actif = true): Gn
    {
        return GnFactory::createOne(['date_debut' => new \DateTime($debut), 'actif' => $actif]);
    }

    private function point(float $x, float $y): string
    {
        return json_encode(['type' => 'Feature', 'properties' => [], 'geometry' => ['type' => 'Point', 'coordinates' => [$x, $y]]], \JSON_THROW_ON_ERROR);
    }

    private function carre(float $x, float $y): string
    {
        return \sprintf('{"type":"Feature","properties":{},"geometry":{"type":"Polygon","coordinates":[[[%1$s,%2$s],[%3$s,%2$s],[%3$s,%4$s],[%1$s,%4$s],[%1$s,%2$s]]]}}', $x, $y, $x + 10, $y - 10);
    }

    /** Groupe qui possède un fief avec un port. */
    private function groupeAvecPort(): Groupe
    {
        $port = (new Construction())
            ->setLabel('Port')
            ->setDescription('Port')
            ->setDefense(0)
            ->setIcone(IconeConstruction::PORT);
        $this->em()->persist($port);
        $groupe = GroupeFactory::createOne();
        $id = TerritoireFactory::createOne(['nom' => 'Fief du port', 'territoire' => TerritoireFactory::new(), 'groupe' => $groupe])->getId();
        $this->em()->find(Territoire::class, $id)?->addConstruction($port);
        $this->em()->flush();

        return $groupe;
    }

    /** @return iterable<string, array{string, bool, bool}> */
    public static function roles(): iterable
    {
        yield 'joueur' => ['ROLE_USER', false, false];
        yield 'orga' => ['ROLE_ORGA', false, false];
        yield 'cartographe' => ['ROLE_CARTOGRAPHE', true, false];
        yield 'scénariste' => ['ROLE_SCENARISTE', true, true];
        yield 'admin' => ['ROLE_ADMIN', true, true];
    }

    #[DataProvider('roles')]
    public function testDroitsDeLectureEtDePlacement(string $role, bool $lit, bool $place): void
    {
        $gn = $this->opus('2025-08-14');
        $groupe = GroupeGnFactory::createOne(['gn' => $gn])->getGroupe();
        $navire = $this->service()->creer($groupe, $gn);
        $jeton = $this->connecter($role);

        foreach (['?gn=' . $gn->getId(), '/' . $navire->getNavire()->getId() . '/historique'] as $suite) {
            $this->client->request('GET', self::ADRESSE . $suite);
            static::assertSame($lit, $this->client->getResponse()->isSuccessful(), $suite);
        }

        $demandes = [
            '' => ['gn' => $gn->getId(), 'groupe' => $groupe->getNumero()],
            '/preparer' => ['gn' => $gn->getId()],
            '/' . $navire->getId() => ['etat' => 'coule'],
            '/' . $navire->getId() . '/delete' => [],
        ];
        foreach ($demandes as $suite => $champs) {
            $this->client->request('POST', self::ADRESSE . $suite, [...$champs, '_token' => $jeton]);
            static::assertSame($place, $this->client->getResponse()->isSuccessful(), $suite);
        }
    }

    public function testUnNavirePartDuPortDuFief(): void
    {
        $gn = $this->opus('2025-08-14');
        $groupe = $this->groupeAvecPort();
        GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe]);
        $jeton = $this->connecter('ROLE_SCENARISTE');

        $this->poster('', ['gn' => $gn->getId(), 'groupe' => $groupe->getNumero(), '_token' => $jeton], 201);

        $navire = $this->reponse();
        static::assertSame($groupe->getNumero() . '-1', $navire['numero']);
        static::assertSame('Port de Fief du port', $navire['lieu']);

        $this->poster('/' . $navire['id'], ['geojson' => $this->point(0, -5), '_token' => $jeton]);
        $this->poster('/' . $navire['id'], ['port' => 1, '_token' => $jeton]);
        static::assertSame('Port de Fief du port', $this->reponse()['lieu']);
    }

    public function testUnNumeroSupprimeNEstJamaisRedonne(): void
    {
        $gn = $this->opus('2025-08-14');
        $groupe = GroupeFactory::createOne();
        GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe]);
        $jeton = $this->connecter('ROLE_SCENARISTE');
        $ajout = ['gn' => $gn->getId(), 'groupe' => $groupe->getNumero(), '_token' => $jeton];

        $this->poster('', $ajout, 201);
        $this->poster('/' . $this->reponse()['id'] . '/delete', ['_token' => $jeton]);
        $this->client->request('GET', self::ADRESSE . '?gn=' . $gn->getId());
        static::assertSame([], $this->reponse());

        $this->poster('', $ajout, 201);
        $this->em()->clear();
        $opus = $this->em()->find(NavireOpus::class, $this->reponse()['id']);
        static::assertSame(2, $opus?->getNavire()->getNumero());
        static::assertSame($groupe->getNumero() . '-1', $opus->getNumeroCarte());
    }

    public function testLaListeDesSessionsMontreLesNavires(): void
    {
        $gn = $this->opus('2025-08-14');
        $groupe = $this->groupeAvecPort();
        GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe]);
        $this->service()->creer($groupe, $gn);
        $this->connecter('ROLE_ADMIN');

        $this->client->request('GET', '/groupeGn/' . $groupe->getId() . '/list/');

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('section[aria-labelledby^="navires-"]', $groupe->getNumero() . '-1');
        static::assertSelectorTextContains('section[aria-labelledby^="navires-"]', 'Port de Fief du port');
    }

    public function testLeLieuEstDeduitDuPoint(): void
    {
        $gn = $this->opus('2025-08-14');
        $groupe = GroupeGnFactory::createOne(['gn' => $gn])->getGroupe();
        TerritoireFactory::createOne(['nom' => 'Fief sec', 'territoire' => TerritoireFactory::new(), 'geojson' => $this->carre(100, -100)]);
        $this->em()->persist(new ZoneMaritime('Mer de test', $this->carre(20, -20)));
        $this->em()->persist(new Fleuve('Styx de test', '{"type":"Feature","properties":{},"geometry":{"type":"LineString","coordinates":[[100,-105],[108,-105]]}}'));
        $navire = $this->service()->creer($groupe, $gn);
        $jeton = $this->connecter('ROLE_SCENARISTE');

        foreach ([[25, -25, 'Mer de test'], [104, -105.5, 'Styx de test (fleuve), près de Fief sec'], [105, -101, 'Fleuve, près de Fief sec']] as [$x, $y, $lieu]) {
            $this->poster('/' . $navire->getId(), ['geojson' => $this->point($x, $y), '_token' => $jeton]);
            static::assertSame($lieu, $this->reponse()['lieu']);
        }
    }

    public function testLesNaviresSontRenumerotesAChaqueOpus(): void
    {
        $ancien = $this->opus('2025-08-14', actif: false);
        $nouveau = $this->opus('2027-08-14');
        $groupe = GroupeGnFactory::createOne(['gn' => $ancien])->getGroupe();
        GroupeGnFactory::createOne(['gn' => $nouveau, 'groupe' => $groupe]);
        [$premier, $coule, $dernier] = [$this->service()->creer($groupe, $ancien), $this->service()->creer($groupe, $ancien), $this->service()->creer($groupe, $ancien)];
        $jeton = $this->connecter('ROLE_SCENARISTE');
        $this->poster('/' . $coule->getId(), ['etat' => 'coule', '_token' => $jeton]);
        $this->poster('/' . $dernier->getId(), ['geojson' => $this->point(5, -5), '_token' => $jeton]);

        $this->poster('/preparer', ['gn' => $nouveau->getId(), '_token' => $jeton]);
        static::assertSame(2, $this->reponse()['repris']);
        // Relancer ne crée pas de doublon
        $this->poster('/preparer', ['gn' => $nouveau->getId(), '_token' => $jeton]);
        static::assertSame(0, $this->reponse()['repris']);

        $numero = $groupe->getNumero();
        $this->client->request('GET', self::ADRESSE . '?gn=' . $nouveau->getId());
        static::assertSame([$numero . '-1', $numero . '-2'], array_column($this->reponse(), 'numero'));
        static::assertSame([1, 3], array_column($this->reponse(), 'numeroPermanent'), "Le vrai numéro et l'id ne changent pas");
        static::assertSame([$premier->getNavire()->getId(), $dernier->getNavire()->getId()], array_column($this->reponse(), 'navire'));
        static::assertSame($this->point(5, -5), $this->reponse()[1]['geojson']);

        // La carte de l'ancien opus garde ses numéros, le navire coulé et des positions figées
        $this->client->request('GET', self::ADRESSE . '?gn=' . $ancien->getId());
        static::assertSame([$numero . '-1', $numero . '-2', $numero . '-3'], array_column($this->reponse(), 'numero'));
        static::assertSame([true, false, true], array_column($this->reponse(), 'fige'));
        $this->poster('/' . $dernier->getId(), ['geojson' => $this->point(6, -6), '_token' => $jeton], 400);

        // Un nouveau navire prend un numéro permanent neuf
        $this->poster('', ['gn' => $nouveau->getId(), 'groupe' => $numero, '_token' => $jeton], 201);
        static::assertSame([$numero . '-3', 4], [$this->reponse()['numero'], $this->reponse()['numeroPermanent']]);

        $this->client->request('GET', self::ADRESSE . '/' . $dernier->getNavire()->getId() . '/historique');
        static::assertSame([$numero . '-2', $numero . '-3'], array_column($this->reponse(), 'numero'));
    }

    public function testDemandesInvalidesRefusees(): void
    {
        $gn = $this->opus('2025-08-14');
        $ferme = $this->opus('2027-08-14', actif: false);
        $groupe = GroupeGnFactory::createOne(['gn' => $gn])->getGroupe();
        $navire = $this->service()->creer($groupe, $gn);
        $this->em()->persist(new NavireOpus($navire->getNavire(), $this->opus('2023-08-14'), 1));
        $this->em()->flush();
        $jeton = $this->connecter('ROLE_SCENARISTE');
        $suite = '/' . $navire->getId();

        $this->poster('', ['gn' => $gn->getId(), 'groupe' => $groupe->getNumero()], 403);
        $this->poster($suite, ['etat' => 'coule'], 403);
        $this->poster('', ['gn' => $gn->getId(), 'groupe' => 999999, '_token' => $jeton], 400);
        $this->poster('/preparer', ['gn' => $ferme->getId(), '_token' => $jeton], 400);
        $this->poster($suite, ['etat' => 'volant', '_token' => $jeton], 400);
        $this->poster($suite, ['geojson' => $this->carre(0, 0), '_token' => $jeton], 400);
        $this->poster($suite, ['port' => 1, '_token' => $jeton], 400);
        // Il a déjà une histoire
        $this->poster($suite . '/delete', ['_token' => $jeton], 400);

        $this->em()->clear();
        static::assertSame(NavireEtat::A_FLOT, $this->em()->find(NavireOpus::class, $navire->getId())?->getEtat());
    }

    /** @return iterable<string, array{bool, bool, string}> navigateur désigné, suzerain désigné, joueur qui décide */
    public static function decideurs(): iterable
    {
        yield 'navigateur désigné' => [true, true, 'navigateur'];
        yield 'sans navigateur, le suzerain' => [false, true, 'suzerain'];
        yield 'sans navigateur ni suzerain, le responsable' => [false, false, 'responsable'];
    }

    #[DataProvider('decideurs')]
    public function testSeulLeDecideurVoitEtNommeLesNavires(bool $avecNavigateur, bool $avecSuzerain, string $decideur): void
    {
        $gn = $this->opus('2025-08-14');
        $groupe = GroupeFactory::createOne();
        $session = GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe]);
        $joueurs = [];
        foreach (['navigateur', 'suzerain', 'responsable', 'membre'] as $qui) {
            $joueurs[$qui] = UserFactory::createOne();
            $personnage = PersonnageFactory::createOne(['user' => $joueurs[$qui], 'groupe' => $groupe]);
            $participant = ParticipantFactory::createOne(['gn' => $gn, 'user' => $joueurs[$qui], 'personnage' => $personnage, 'groupeGn' => $session]);
            match (true) {
                'navigateur' === $qui && $avecNavigateur => $session->setNavigateur($personnage),
                'suzerain' === $qui && $avecSuzerain => $session->setSuzerain($personnage),
                'responsable' === $qui => $session->setParticipant($participant),
                default => null,
            };
        }
        $this->em()->flush();
        $navire = $this->service()->creer($groupe, $gn)->getNavire();
        $ids = array_map(static fn (User $joueur): int => (int) $joueur->getId(), $joueurs);
        $page = \sprintf('/groupe/%d/detail/domaine/gn/%d/groupeGn/%d', $groupe->getId(), $gn->getId(), $session->getId());

        foreach ($ids as $qui => $id) {
            $this->em()->clear();
            $this->connecterJoueur($id);
            $formulaires = $this->client->request('GET', $page)->filter('form[action*="/alias/"]');
            static::assertResponseIsSuccessful();
            static::assertCount($qui === $decideur ? 1 : 0, $formulaires, $qui);

            $jeton = $this->jetonCarte($this->client, NavireController::JETON);
            $this->client->request('POST', self::ADRESSE . '/' . $navire->getId() . '/alias/' . $session->getId(), ['alias' => 'La ' . $qui, '_token' => $jeton]);
            static::assertSame($qui === $decideur, $this->client->getResponse()->isRedirect($page), $qui);
        }

        $this->em()->clear();
        static::assertSame('La ' . $decideur, $this->em()->find(Navire::class, $navire->getId())?->getAlias());
    }

    public function testUnAncienNavigateurNeRenommePlusLesNavires(): void
    {
        $groupe = GroupeFactory::createOne();
        $joueur = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $joueur, 'groupe' => $groupe]);
        $gn = $this->opus('2025-08-14');
        $ancienne = GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe, 'navigateur' => $personnage]);
        $navire = $this->service()->creer($groupe, $gn)->getNavire();
        GroupeGnFactory::createOne(['gn' => $this->opus('2027-08-14'), 'groupe' => $groupe]);
        $ids = [$navire->getId(), $ancienne->getId(), $joueur->getId()];
        $this->em()->clear();
        $this->connecterJoueur((int) $ids[2]);

        $this->client->request('POST', self::ADRESSE . '/' . $ids[0] . '/alias/' . $ids[1], ['alias' => 'Trop tard', '_token' => $this->jetonCarte($this->client, NavireController::JETON)]);

        $this->em()->clear();
        static::assertNull($this->em()->find(Navire::class, $ids[0])?->getAlias());
    }

    public function testLesNaviresDUnAutreGroupeSontIntouchables(): void
    {
        $gn = $this->opus('2025-08-14');
        $joueur = UserFactory::createOne();
        $session = GroupeGnFactory::createOne(['gn' => $gn, 'navigateur' => PersonnageFactory::new(['user' => $joueur])]);
        $autre = $this
            ->service()
            ->creer(GroupeGnFactory::createOne(['gn' => $gn])->getGroupe(), $gn)
            ->getNavire();
        $this->client->loginUser($joueur);

        $this->client->request('POST', self::ADRESSE . '/' . $autre->getId() . '/alias/' . $session->getId(), [
            'alias' => 'Pirate',
            '_token' => $this->jetonCarte($this->client, NavireController::JETON),
        ]);

        static::assertResponseStatusCodeSame(404);
    }

    public function testLAncienSymboleNavireNeSePosePlusMaisResteAffiche(): void
    {
        $gn = $this->opus('2025-08-14');
        $this->em()->persist((new CarteSymbole(CarteSymboleType::NAVIRE, $this->point(1, -1), $gn))->setLibelle('Ancien'));
        $this->em()->flush();
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_CARTOGRAPHE']]));
        $jeton = $this->jetonCarte($this->client);

        $this->client->request('POST', '/world/magna-carta/symboles', ['type' => 'navire', 'geojson' => $this->point(1, -1), 'gn' => $gn->getId(), '_token' => $jeton]);
        static::assertResponseStatusCodeSame(400);
        $this->client->request('GET', '/world/magna-carta/symboles?gn=' . $gn->getId());
        static::assertSame(['Ancien'], array_column($this->reponse(), 'libelle'));
        static::assertCount(0, $this->client->request('GET', '/magna-carta')->filter('button[data-type="navire"]'));
    }

    public function testLaRepriseProposeUnePositionEtSeRelanceSansDoublon(): void
    {
        $gn = $this->opus('2025-08-14');
        $groupe = GroupeFactory::createOne();
        GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe, 'bateaux' => 3, 'bateaux_localisation' => "2 Navires sur la mer d'essai\nQuelque part"]);
        $this->em()->persist(new ZoneMaritime("Mer d'essai", $this->carre(20, -20)));
        $this->em()->flush();
        $noyau = $this->client->getKernel();
        $commande = new CommandTester((new Application($noyau))->find('app:navires:reprise'));

        $commande->execute(['--gn' => $gn->getId()]);
        $this->em()->clear();
        static::assertSame(0, $this->em()->getRepository(Navire::class)->count(['groupe' => $groupe->getId()]), 'La simulation ne doit rien écrire');

        foreach ([1, 2] as $passage) {
            $commande->execute(['--gn' => $gn->getId(), '--apply' => true]);
            $commande->assertCommandIsSuccessful();
            $this->em()->clear();
            $session = $this->em()->getRepository(GroupeGn::class)->findOneBy(['gn' => $gn->getId(), 'groupe' => $groupe->getId()]);
            static::assertNotNull($session?->getGn());
            $navires = $this->em()->getRepository(NavireOpus::class)->findPourOpus($session->getGn(), $session->getGroupe());
            static::assertSame(["Mer d'essai", "Mer d'essai", 'Position inconnue'], array_map(static fn (NavireOpus $opus): string => $opus->getLieu(), $navires), 'passage ' . $passage);
            static::assertSame([false, false, false], array_map(static fn (NavireOpus $opus): bool => $opus->isConfirme(), $navires));
        }
    }
}
