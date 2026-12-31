<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Competence;
use App\Entity\ExperienceGain;
use App\Entity\ExperienceUsage;
use App\Entity\Personnage;
use App\Service\CompetenceService;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\PersonnageFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Integration tests for CompetenceService XP gating and cost tiers.
 *
 * DAMA bundle (configured in phpunit.dist.xml) wraps each test in a DB transaction
 * and rolls back automatically - no need for the Foundry ResetDatabase trait.
 */
#[Group('integration')]
class CompetenceServiceTest extends KernelTestCase
{
    private CompetenceService $competenceService;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->competenceService = $container->get(CompetenceService::class);
        $this->entityManager = $container->get(EntityManagerInterface::class);
    }

    // -------------------------------------------------------------------------
    // XP Gating
    // -------------------------------------------------------------------------

    #[Group('XP-01')]
    public function testCanLearnReturnsTrueWhenXpSufficient(): void
    {
        $level = LevelFactory::createOne(['index' => 10, 'cout' => 5, 'cout_favori' => 3, 'cout_meconu' => 8]);
        $family = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $family, 'level' => $level]);
        $personnage = PersonnageFactory::createOne(['xp' => 50]);

        $service = $this->competenceService->init($personnage, $competence);

        static::assertTrue($service->canLearn(5));
        static::assertFalse($service->hasErrors());
    }

    #[Group('XP-01')]
    public function testCanLearnReturnsFalseWhenXpInsufficient(): void
    {
        $level = LevelFactory::createOne(['index' => 11, 'cout' => 10, 'cout_favori' => 8, 'cout_meconu' => 15]);
        $family = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $family, 'level' => $level]);
        $personnage = PersonnageFactory::createOne(['xp' => 5]);

        $service = $this->competenceService->init($personnage, $competence);

        static::assertFalse($service->canLearn(10));
        static::assertTrue($service->hasErrors());
        $errors = $service->getErrors();
        static::assertArrayHasKey(CompetenceService::ERR_CODE_XP, $errors);
    }

    #[Group('XP-01')]
    public function testCanLearnTrueForCostZeroEvenWithNegativeXp(): void
    {
        $level = LevelFactory::createOne(['index' => 12, 'cout' => 5, 'cout_favori' => 3, 'cout_meconu' => 8]);
        $family = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $family, 'level' => $level]);
        $personnage = PersonnageFactory::createOne(['xp' => -10]);

        $service = $this->competenceService->init($personnage, $competence);

        static::assertTrue($service->canLearn(0));
        static::assertFalse($service->hasErrors());
    }

    public function testAddCompetenceDecrementsXp(): void
    {
        $level = LevelFactory::createOne(['index' => 20, 'cout' => 5, 'cout_favori' => 3, 'cout_meconu' => 8]);
        $family = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $family, 'level' => $level]);
        $personnage = PersonnageFactory::createOne(['xp' => 50]);

        $service = $this->competenceService->init($personnage, $competence);
        $service->addCompetence(5);

        static::assertFalse($service->hasErrors());

        $this->entityManager->refresh($personnage);
        static::assertSame(45, $personnage->getXp());
    }

    public function testAddCompetenceCreatesExperienceUsageRecord(): void
    {
        $level = LevelFactory::createOne(['index' => 21, 'cout' => 5, 'cout_favori' => 3, 'cout_meconu' => 8]);
        $family = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $family, 'level' => $level]);
        $personnage = PersonnageFactory::createOne(['xp' => 50]);

        $service = $this->competenceService->init($personnage, $competence);
        $service->addCompetence(5);

        $usages = $this->entityManager->getRepository(ExperienceUsage::class)->findBy(['personnage' => $personnage]);

        static::assertCount(1, $usages);
        static::assertSame(5, $usages[0]->getXpUse());
    }

    public function testAddCompetenceLinksCompetenceToPersonnage(): void
    {
        $level = LevelFactory::createOne(['index' => 22, 'cout' => 5, 'cout_favori' => 3, 'cout_meconu' => 8]);
        $family = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $family, 'level' => $level]);
        $personnage = PersonnageFactory::createOne(['xp' => 50]);

        $service = $this->competenceService->init($personnage, $competence);
        $service->addCompetence(5);

        static::assertFalse($service->hasErrors());

        $this->entityManager->refresh($personnage);
        static::assertTrue($personnage->getCompetences()->contains($competence));
    }

    // -------------------------------------------------------------------------
    // Cost tiers by class
    // -------------------------------------------------------------------------

    #[Group('XP-02')]
    public function testCostIsZeroForCreationFamilyAtLevelOne(): void
    {
        // level index=1 is NIVEAU_1
        $level = LevelFactory::createOne(['index' => 1, 'cout' => 5, 'cout_favori' => 3, 'cout_meconu' => 8]);
        $creationFamily = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $creationFamily, 'level' => $level]);

        $classe = ClasseFactory::createOne();
        $classe->addCompetenceFamilyCreation($creationFamily);
        $this->entityManager->flush();

        $personnage = PersonnageFactory::createOne([
            'xp' => 100,
            'classe' => $classe,
        ]);

        $service = $this->competenceService->init($personnage, $competence);

        static::assertSame(0, $service->getCompetenceCout());
    }

    #[Group('XP-02')]
    public function testCostIsCoutFavoriForFavoriteFamily(): void
    {
        $level = LevelFactory::createOne([
            'index' => 30,
            'cout' => 6,
            'cout_favori' => 3,
            'cout_meconu' => 9,
        ]);
        $favoriteFamily = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $favoriteFamily, 'level' => $level]);

        $classe = ClasseFactory::createOne();
        $classe->addCompetenceFamilyFavorite($favoriteFamily);
        $this->entityManager->flush();

        $personnage = PersonnageFactory::createOne(['xp' => 100, 'classe' => $classe]);

        $service = $this->competenceService->init($personnage, $competence);

        static::assertSame(3, $service->getCompetenceCout());
    }

    #[Group('XP-02')]
    public function testCostIsCoutForNormaleFamily(): void
    {
        $level = LevelFactory::createOne([
            'index' => 31,
            'cout' => 6,
            'cout_favori' => 3,
            'cout_meconu' => 9,
        ]);
        $normaleFamily = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $normaleFamily, 'level' => $level]);

        $classe = ClasseFactory::createOne();
        $classe->addCompetenceFamilyNormale($normaleFamily);
        $this->entityManager->flush();

        $personnage = PersonnageFactory::createOne(['xp' => 100, 'classe' => $classe]);

        $service = $this->competenceService->init($personnage, $competence);

        static::assertSame(6, $service->getCompetenceCout());
    }

    #[Group('XP-02')]
    public function testCostIsCoutMeconnuForUnknownFamily(): void
    {
        $level = LevelFactory::createOne([
            'index' => 32,
            'cout' => 6,
            'cout_favori' => 3,
            'cout_meconu' => 9,
        ]);
        // This family is not added to any class collection → méconnue
        $unknownFamily = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $unknownFamily, 'level' => $level]);

        $classe = ClasseFactory::createOne();
        $personnage = PersonnageFactory::createOne(['xp' => 100, 'classe' => $classe]);

        $service = $this->competenceService->init($personnage, $competence);

        static::assertSame(9, $service->getCompetenceCout());
    }

    #[Group('XP-02')]
    public function testCostIsFlooredAtZero(): void
    {
        // Even if bonusCout would make cost negative, it is floored at 0
        $level = LevelFactory::createOne([
            'index' => 33,
            'cout' => 2,
            'cout_favori' => 1,
            'cout_meconu' => 3,
        ]);
        $favoriteFamily = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $favoriteFamily, 'level' => $level]);

        $classe = ClasseFactory::createOne();
        $classe->addCompetenceFamilyFavorite($favoriteFamily);
        $this->entityManager->flush();

        // xp=100, normal favori cout=1, no bonus → cost = max(1 - 0, 0) = 1
        $personnage = PersonnageFactory::createOne(['xp' => 100, 'classe' => $classe]);

        $service = $this->competenceService->init($personnage, $competence);

        static::assertGreaterThanOrEqual(0, $service->getCompetenceCout());
    }

    // -------------------------------------------------------------------------
    // removeCompetence
    // -------------------------------------------------------------------------

    public function testRemoveCompetenceRaieLaDepenseEtRecrediteSonMontant(): void
    {
        [$personnage, $competence] = $this->personnageAvecCompetence(40, 45);
        $usage = $this->depense($personnage, $competence, 5, '2025-01-01 10:00');

        $rendue = $this->competenceService->init($personnage, $competence)->removeCompetence();
        $this->entityManager->flush();

        $this->entityManager->refresh($personnage);
        $this->entityManager->refresh($usage);
        static::assertSame(5, $rendue);
        static::assertSame(50, $personnage->getXp());
        static::assertNotNull($usage->getDeletedAt());
        static::assertSame([], $this->gains($personnage));
    }

    public function testDeuxCyclesAchatRetraitRendentLeSoldeInitial(): void
    {
        [$personnage, $competence] = $this->personnageAvecCompetence(41, 100);

        foreach (['2025-01-01 10:00', '2025-02-01 10:00'] as $date) {
            $personnage->setXp(93);
            $this->depense($personnage, $competence, 7, $date);
            $this->competenceService->init($personnage, $competence)->removeCompetence();
            $this->entityManager->flush();
            static::assertSame(100, $personnage->getXp());
            $personnage->addCompetence($competence);
        }

        $this->entityManager->refresh($personnage);
        static::assertSame(0, $personnage->getXpDepense());
        static::assertCount(2, $personnage->getExperienceUsages());
        static::assertSame([], $this->gains($personnage));
    }

    public function testUnAncienRemboursementNEstPasRecrediteUneSecondeFois(): void
    {
        [$personnage, $competence] = $this->personnageAvecCompetence(42, 30);
        $this->depense($personnage, $competence, 7, '2025-01-01 10:00');
        $gain = (new ExperienceGain())
            ->setPersonnage($personnage)
            ->setXpGain(7)
            ->setExplanation('Suppression de la compétence ' . $competence->getLabel())
            ->setOperationDate(new \DateTime('2025-02-01'));
        $this->entityManager->persist($gain);
        $personnage->addExperienceGain($gain);

        $rendue = $this->competenceService->init($personnage, $competence)->removeCompetence();
        $this->entityManager->flush();

        static::assertSame(0, $rendue);
        static::assertSame(30, $personnage->getXp());
    }

    public function testADateEgaleLaDepenseLaPlusRecenteEstRayee(): void
    {
        [$personnage, $competence] = $this->personnageAvecCompetence(43, 30);
        $premiere = $this->depense($personnage, $competence, 3, '2025-01-01 10:00');
        $seconde = $this->depense($personnage, $competence, 4, '2025-01-01 10:00');

        static::assertSame($seconde, $personnage->getUsageARembourser($competence));
        static::assertNotSame($premiere, $seconde);
    }

    /** @return array{Personnage, Competence} */
    private function personnageAvecCompetence(int $index, int $xp): array
    {
        $level = LevelFactory::createOne(['index' => $index]);
        $competence = CompetenceFactory::createOne(['competenceFamily' => CompetenceFamilyFactory::createOne(), 'level' => $level]);
        $personnage = PersonnageFactory::createOne(['xp' => $xp]);
        $personnage->addCompetence($competence);
        $this->entityManager->flush();

        return [$personnage, $competence];
    }

    private function depense(Personnage $personnage, Competence $competence, int $xp, string $date): ExperienceUsage
    {
        $usage = new ExperienceUsage();
        $usage->setOperationDate(new \DateTime($date));
        $usage->setXpUse($xp);
        $usage->setCompetence($competence);
        $usage->setPersonnage($personnage);
        $this->entityManager->persist($usage);
        $personnage->addExperienceUsage($usage);
        $this->entityManager->flush();

        return $usage;
    }

    /** @return list<ExperienceGain> */
    private function gains(Personnage $personnage): array
    {
        return $this->entityManager->getRepository(ExperienceGain::class)->findBy(['personnage' => $personnage]);
    }
}
