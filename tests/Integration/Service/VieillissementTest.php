<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Age;
use App\Entity\CompetenceFamily;
use App\Entity\GnTimelineStep;
use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Entity\PersonnageChronologie;
use App\Entity\PersonnageHasToken;
use App\Entity\Token;
use App\Enum\ChronologyType;
use App\Enum\CompetenceFamilyType;
use App\Enum\GnTimelineType;
use App\Enum\LogActionType;
use App\Repository\PersonnageRepository;
use App\Service\GnTimeline\VieillissementHandler;
use App\Service\PersonnageVieillissementService;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\PersonnageFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Vieillissement et mort de vieillesse (comportement actuel du code, règle à confirmer, voir PERS-02 dans
 * docs/rulebook-brouillons/vieillissement-verrouillage.md).
 *
 * Seuil de base 60 ans, +10 avec Survie maître, +20 avec Survie grand maître, +5 par consommation de fruits et légumes
 * (2 au plus), plus ou moins l'effet des jetons. Les tranches marquées immortelles ne meurent pas et sont conservées.
 */
// @mago-expect lint:too-many-methods
#[Group('integration')]
#[Group('PERS-02')]
final class VieillissementTest extends KernelTestCase
{
    private const int DATE_JEU = 900;

    private EntityManagerInterface $em;

    private PersonnageVieillissementService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->service = static::getContainer()->get(PersonnageVieillissementService::class);

        // Tranches d'âge à id fixe, reprises par personnage()
        $connexion = $this->em->getConnection();
        foreach ([[3, 'Adulte', 15], [5, 'Vieux', 55], [7, 'Immortel', 500]] as [$id, $label, $minimum]) {
            $connexion->insert('age', ['id' => $id, 'label' => $label, 'enableCreation' => 0, 'minimumValue' => $minimum, 'immortel' => (int) ($minimum >= 500), 'discr' => 'extended']);
        }

        GnFactory::createOne(['date_jeu' => self::DATE_JEU, 'date_fin' => new \DateTime('-1 month')]);
    }

    /** @return iterable<string, array{int, list<int>, bool}> */
    public static function seuils(): iterable
    {
        yield 'sans bonus, 59 ans' => [59, [], false];
        yield 'sans bonus, 60 ans' => [60, [], true];
        yield 'Survie expert, sans bonus' => [60, [3], true];
        yield 'Survie maître, 69 ans' => [69, [4], false];
        yield 'Survie maître, 70 ans' => [70, [4], true];
        yield 'Survie grand maître seul, 79 ans' => [79, [5], false];
        yield 'Survie grand maître seul, 80 ans' => [80, [5], true];
        // Un grand maître a aussi le niveau maître : les deux bonus s'ajoutent.
        yield 'Survie maître et grand maître, 89 ans' => [89, [4, 5], false];
        yield 'Survie maître et grand maître, 90 ans' => [90, [4, 5], true];
    }

    /** @param list<int> $niveauxSurvie */
    #[DataProvider('seuils')]
    public function testLeSeuilDeMortDependDeLaSurvie(int $age, array $niveauxSurvie, bool $meurt): void
    {
        $personnage = $this->personnage($age);
        if ([] !== $niveauxSurvie) {
            // La famille est reconnue par son id (CompetenceFamilyType::getId()), pas par son libellé.
            $survie = CompetenceFamilyType::SURVIVAL->getId();
            $this->em->getConnection()->insert('competence_family', ['id' => $survie, 'label' => 'Survie', 'discr' => 'extended']);
            foreach ($niveauxSurvie as $niveau) {
                $personnage->addCompetence(CompetenceFactory::createOne([
                    'competenceFamily' => $this->em->find(CompetenceFamily::class, $survie),
                    'level' => LevelFactory::createOne(['index' => $niveau]),
                ]));
            }
        }

        static::assertSame($meurt, $this->service->checkDieOfOldAge($personnage));
        static::assertSame(!$meurt, $personnage->getVivant());
    }

    public function testLesFruitsEtLegumesRepoussentLeSeuilDeCinqAnsDeuxFoisAuPlus(): void
    {
        $uneFois = $this->personnage(64);
        $uneFoisAuSeuil = $this->personnage(65);
        $this->chronologie($uneFois, ChronologyType::FRUITS_AND_VEGETABLES->value);
        $this->chronologie($uneFoisAuSeuil, ChronologyType::FRUITS_AND_VEGETABLES->value);
        $repousse = $this->personnage(69);
        $plafonne = $this->personnage(70);
        foreach ([$repousse, $plafonne] as $personnage) {
            foreach ([1, 2, 3] as $_) {
                $this->chronologie($personnage, ChronologyType::FRUITS_AND_VEGETABLES->value);
            }
        }

        static::assertFalse($this->service->checkDieOfOldAge($uneFois));
        static::assertTrue($this->service->checkDieOfOldAge($uneFoisAuSeuil));
        static::assertFalse($this->service->checkDieOfOldAge($repousse));
        static::assertTrue($this->service->checkDieOfOldAge($plafonne));
    }

    public function testAuSeuilExactLaMortEstDateeDuDernierGnJoue(): void
    {
        $personnage = $this->personnage(60);

        static::assertTrue($this->service->checkDieOfOldAge($personnage));

        static::assertSame(60, $personnage->getAgeReel());
        static::assertSame([self::DATE_JEU], $this->anneesDeMort($personnage));
    }

    public function testAuDelaDuSeuilLaMortEstAvanceeDeUnAQuatreAns(): void
    {
        $personnage = $this->personnage(66);

        static::assertTrue($this->service->checkDieOfOldAge($personnage));

        $recul = 66 - (int) $personnage->getAgeReel();
        static::assertGreaterThanOrEqual(1, $recul);
        static::assertLessThanOrEqual(4, $recul);
        // L'année de la mort avance d'autant que l'âge recule.
        static::assertSame([self::DATE_JEU + $recul], $this->anneesDeMort($personnage));
    }

    public function testUnMortOuUnImmortelNeMeurtPas(): void
    {
        $mort = $this->personnage(90);
        $mort->setVivant(false);
        $immortel = $this->personnage(600, ageId: 7);

        static::assertFalse($this->service->checkDieOfOldAge($mort));
        static::assertFalse($this->service->checkDieOfOldAge($immortel));
        static::assertTrue($immortel->getVivant());
    }

    public function testVieillirTousAjouteLesAnneesUneSeuleFoisParGnPuisVerifieLesMorts(): void
    {
        // Les personnages sont déjà chargés en mémoire, comme après une autre étape de la timeline : la vérification de la
        // mort doit porter sur l'âge mis à jour en base, pas sur l'âge périmé de l'objet chargé.
        $jeune = $this->personnage(30, ageId: 3);
        $doyen = $this->personnage(55);

        iterator_to_array($this->service->vieillirTous(5, 60));

        static::assertSame([35, true], $this->etat($jeune));
        static::assertSame([60, false], $this->etat($doyen));
        static::assertSame(1, $this->em->getRepository(LogAction::class)->count(['type' => LogActionType::AGING_CHARACTERS->value]));

        // Relance pour le même GN : pas d'années en plus, mais la vérification des morts est refaite.
        iterator_to_array($this->service->vieillirTous(5, 60));
        static::assertSame([35, true], $this->etat($jeune));

        // Avec force, les années sont ajoutées de nouveau.
        iterator_to_array($this->service->vieillirTous(5, 60, force: true));
        static::assertSame([40, true], $this->etat($jeune));
    }

    /** Un personnage rangé parmi les immortels malgré un âge réel ordinaire (bénédiction) y reste en vieillissant. */
    public function testVieillirConserveLaTrancheImmortelleEtDeduitLesAutres(): void
    {
        $beni = $this->personnage(58, ageId: 7);
        $jeune = $this->personnage(52, ageId: 3);

        iterator_to_array($this->service->vieillirTous(5, 70));

        static::assertSame([63, true], $this->etat($beni));
        static::assertSame(7, $this->em->find(Personnage::class, $beni->getId())?->getAge()->getId());
        static::assertSame([57, true], $this->etat($jeune));
        static::assertSame(5, $this->em->find(Personnage::class, $jeune->getId())?->getAge()->getId());
    }

    /** Les morts ne sont pas revérifiés, même très âgés. */
    public function testLesMortsNeSontPasRevus(): void
    {
        $mort = $this->personnage(80);
        $mort->setVivant(false);
        $vivant = $this->personnage(80);
        $this->em->flush();

        $ids = array_map(static fn (Personnage $p): ?int => $p->getId(), static::getContainer()->get(PersonnageRepository::class)->findAllElder(60));

        static::assertContains($vivant->getId(), $ids);
        static::assertNotContains($mort->getId(), $ids);
    }

    /** Une espérance de vie réduite fait vérifier la mort avant l'âge de base. */
    public function testVieillirVerifieLesEsperancesDeVieReduites(): void
    {
        $maudit = $this->personnage(40, ageId: 3);
        $sauf = $this->personnage(40, ageId: 3);
        $token = (new Token())
            ->setLabel('Malédiction')
            ->setTag('MALEDICTION');
        $this->em->persist($token);
        foreach ([[$maudit, -15], [$sauf, -14]] as [$personnage, $annees]) {
            $this->em->persist(
                (new PersonnageHasToken())
                    ->setPersonnage($personnage)
                    ->setToken($token)
                    ->setAnneesEsperance($annees),
            );
        }
        $this->em->flush();

        iterator_to_array($this->service->vieillirTous(5, 60));

        static::assertSame([45, false], $this->etat($maudit));
        static::assertSame([45, true], $this->etat($sauf));
    }

    public function testLEtapeDeTimelineUtiliseSesValeursOuLesDefauts(): void
    {
        $doyen = $this->personnage(50);
        $handler = static::getContainer()->get(VieillissementHandler::class);

        $message = $handler->executer(
            (new GnTimelineStep())
                ->setType(GnTimelineType::VIEILLISSEMENT)
                ->setAnnees(4)
                ->setAgeMort(54),
        );

        static::assertStringContainsString('+4 ans, mort de vieillesse possible dès 54 ans', $message);
        static::assertSame([54, false], $this->etat($doyen));

        $message = $handler->executer((new GnTimelineStep())->setType(GnTimelineType::VIEILLISSEMENT));

        static::assertStringContainsString(\sprintf('+%d ans, mort de vieillesse possible dès %d ans', GnTimelineStep::ANNEES_DEFAUT, GnTimelineStep::AGE_MORT_DEFAUT), $message);
    }

    private function personnage(int $age, int $ageId = 5): Personnage
    {
        return PersonnageFactory::createOne(['ageReel' => $age, 'age' => $this->em->find(Age::class, $ageId)]);
    }

    private function chronologie(Personnage $personnage, string $evenement): void
    {
        $chronologie = (new PersonnageChronologie())
            ->setPersonnage($personnage)
            ->setEvenement($evenement)
            ->setAnnee(self::DATE_JEU);
        $personnage->getPersonnageChronologie()->add($chronologie);
        $this->em->persist($chronologie);
        $this->em->flush();
    }

    /** @return list<int|null> */
    private function anneesDeMort(Personnage $personnage): array
    {
        return array_map(static fn (PersonnageChronologie $c): ?int => $c->getAnnee(), $this->em
            ->getRepository(PersonnageChronologie::class)
            ->findBy(['personnage' => $personnage, 'evenement' => 'Mort de vieillesse']));
    }

    /** @return array{int|null, bool|null} */
    private function etat(Personnage $personnage): array
    {
        $this->em->clear();
        $relu = $this->em->find(Personnage::class, $personnage->getId());
        static::assertNotNull($relu);

        return [$relu->getAgeReel(), $relu->getVivant()];
    }
}
