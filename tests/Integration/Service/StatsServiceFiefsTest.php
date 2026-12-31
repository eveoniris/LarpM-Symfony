<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Territoire;
use App\Enum\IconeConstruction;
use App\Service\StatsService;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Integration tests for StatsService::getFiefsState() and getAlchimieHerboristeGn().
 *
 * Les constructions sont reconnues par leur icône et les familles de compétences
 * par leur libellé, jamais par leur identifiant : les identifiants sont ici
 * volontairement différents de ceux d'origine.
 */
#[Group('integration')]
class StatsServiceFiefsTest extends KernelTestCase
{
    private StatsService $statsService;
    private EntityManagerInterface $entityManager;
    private int $nextConstructionId = 101;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->statsService = $container->get(StatsService::class);
        $this->entityManager = $container->get(EntityManagerInterface::class);
    }

    private function fief(string $statut = 'stable'): Territoire
    {
        return TerritoireFactory::createOne([
            'territoire' => TerritoireFactory::createOne(),
            'statut' => $statut,
            'tresor' => 100,
            'resistance' => 10,
        ]);
    }

    private function construire(Territoire $fief, string $label, ?IconeConstruction $icone): void
    {
        $id = $this->nextConstructionId++;
        $connection = $this->entityManager->getConnection();
        $connection->insert('construction', [
            'id' => $id,
            'label' => $label,
            'defense' => 0,
            'revenu' => 0,
            'icone' => $icone?->value,
            'discr' => 'extended',
        ]);
        $connection->insert('territoire_has_construction', [
            'territoire_id' => $fief->getId(),
            'construction_id' => $id,
        ]);
    }

    /** @return array<string, mixed> */
    private function etat(Territoire $fief): array
    {
        /** @var list<array<string, mixed>> $fiefs */
        $fiefs = $this->statsService->getFiefsState()->getResult();
        $rows = array_values(array_filter($fiefs, static fn (array $row): bool => $row['id'] === $fief->getId()));

        static::assertCount(1, $rows);

        return $rows[0];
    }

    /** @return iterable<string, array{IconeConstruction, string}> */
    public static function colonnesParIcone(): iterable
    {
        yield 'muraille' => [IconeConstruction::MURAILLE, 'murailles'];
        yield 'bastion' => [IconeConstruction::BASTION, 'bastion'];
        yield 'forteresse' => [IconeConstruction::FORTERESSE, 'forteresse'];
        yield 'temple' => [IconeConstruction::TEMPLE, 'temple'];
        yield 'sanctuaire' => [IconeConstruction::SANCTUAIRE, 'sanctuaire'];
        yield 'comptoir' => [IconeConstruction::COMPTOIR, 'comptoir'];
        yield 'merveille' => [IconeConstruction::MERVEILLE, 'merveille'];
        yield 'palais' => [IconeConstruction::PALAIS, 'palais'];
        yield 'route' => [IconeConstruction::ROUTE, 'route'];
        yield 'port' => [IconeConstruction::PORT, 'port'];
    }

    #[DataProvider('colonnesParIcone')]
    public function testConstructionTicksOnlyTheColumnOfItsIcon(IconeConstruction $icone, string $colonne): void
    {
        $fief = $this->fief();
        $this->construire($fief, 'Bâtiment', $icone);

        $etat = $this->etat($fief);

        foreach (self::colonnesParIcone() as [, $autre]) {
            static::assertSame($autre === $colonne ? 'X' : '', $etat[$autre], $autre);
        }

        // Une construction qui a son icône a sa colonne : ce n'est pas une technologie.
        static::assertNull($etat['technologies']);
    }

    public function testConstructionsWithoutIconAreTheTechnologies(): void
    {
        $fief = $this->fief();
        $this->construire($fief, 'Moulin', null);
        $this->construire($fief, 'Aqueduc', null);
        $this->construire($fief, 'Palais', IconeConstruction::PALAIS);

        static::assertSame('Aqueduc,Moulin', $this->etat($fief)['technologies']);
    }

    public function testMurailleAndForteresseRaiseTheDefenseHalvedWhenUnstable(): void
    {
        foreach (['stable' => '14', 'instable' => '7'] as $statut => $defense) {
            $fief = $this->fief($statut);
            $this->construire($fief, 'Murailles', IconeConstruction::MURAILLE);
            $this->construire($fief, 'Forteresse', IconeConstruction::FORTERESSE);

            static::assertSame($defense, (string) $this->etat($fief)['total_defense'], $statut);
        }
    }

    public function testTwoConstructionsWithTheSameIconCountOnce(): void
    {
        $fief = $this->fief();
        $this->construire($fief, 'Murailles', IconeConstruction::MURAILLE);
        $this->construire($fief, 'Grandes murailles', IconeConstruction::MURAILLE);

        $etat = $this->etat($fief);

        static::assertSame('X', $etat['murailles']);
        static::assertSame('12', (string) $etat['total_defense']);
    }

    public function testAlchimieAndHerboristerieAreFoundByTheirLabel(): void
    {
        $gn = GnFactory::createOne();
        $personnage = PersonnageFactory::createOne(['nom' => 'Alambic']);
        ParticipantFactory::createOne(['personnage' => $personnage, 'user' => UserFactory::createOne(), 'gn' => $gn]);

        $familles = [];
        $niveaux = [];
        foreach (['Alchimie' => 1, 'Herboristerie' => 2, 'Forge' => 3] as $label => $index) {
            $familles[$label] = CompetenceFamilyFactory::createOne(['label' => $label]);
            $niveaux[$index] = LevelFactory::createOne(['index' => $index]);
            CompetenceFactory::createOne([
                'competenceFamily' => $familles[$label],
                'level' => $niveaux[$index],
            ])->addPersonnage($personnage);
        }

        // Le niveau 1 suffit en Alchimie, pas en Herboristerie.
        $novice = PersonnageFactory::createOne(['nom' => 'Mandragore']);
        ParticipantFactory::createOne(['personnage' => $novice, 'user' => UserFactory::createOne(), 'gn' => $gn]);
        CompetenceFactory::createOne([
            'competenceFamily' => $familles['Herboristerie'],
            'level' => $niveaux[1],
        ])->addPersonnage($novice);

        $this->entityManager->flush();

        /** @var list<array{competence: string, niveauMax: int}> $rows */
        $rows = $this->statsService->getAlchimieHerboristeGn($gn)->getResult();

        static::assertSame(['Alchimie' => 1, 'Herboristerie' => 2], array_column($rows, 'niveauMax', 'competence'));
    }
}
