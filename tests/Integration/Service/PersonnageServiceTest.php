<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Service\PersonnageService;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Integration tests for PersonnageService.
 *
 * DAMA bundle wraps each test in a DB transaction and rolls back automatically.
 */
#[Group('integration')]
class PersonnageServiceTest extends KernelTestCase
{
    private PersonnageService $personnageService;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->personnageService = $container->get(PersonnageService::class);
        $this->entityManager = $container->get(EntityManagerInterface::class);
    }

    // -------------------------------------------------------------------------
    // canCreatePersonnage
    // -------------------------------------------------------------------------

    public function testCanCreatePersonnageReturnsTrueWhenUserHasFewerThanMax(): void
    {
        $user = UserFactory::createOne();

        // 2 vivant personnages - below MAX_PER_USER (3)
        PersonnageFactory::createMany(2, ['user' => $user, 'vivant' => true]);

        static::assertTrue($this->personnageService->canCreatePersonnage($user));
    }

    public function testCanCreatePersonnageReturnsFalseWhenUserHasMaxPersonnages(): void
    {
        $user = UserFactory::createOne();

        // 3 vivant personnages - equal to MAX_PER_USER (3)
        PersonnageFactory::createMany(3, ['user' => $user, 'vivant' => true]);

        static::assertFalse($this->personnageService->canCreatePersonnage($user));
    }

    public function testCanCreatePersonnageIgnoresDeadPersonnages(): void
    {
        $user = UserFactory::createOne();

        // 3 dead personnages do NOT count toward the limit
        PersonnageFactory::createMany(3, ['user' => $user, 'vivant' => false]);

        static::assertTrue($this->personnageService->canCreatePersonnage($user));
    }

    public function testCanCreatePersonnageReturnsFalseForNullUser(): void
    {
        // No security context in integration test → null user → returns false
        static::assertFalse($this->personnageService->canCreatePersonnage(null));
    }

    // -------------------------------------------------------------------------
    // canTeachCompetence
    // -------------------------------------------------------------------------

    public function testCanTeachCompetenceReturnsFalseWhenPersonnageDoesNotKnowCompetence(): void
    {
        $level = LevelFactory::createOne(['index' => 3]);
        $family = CompetenceFamilyFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $family, 'level' => $level]);
        $personnage = PersonnageFactory::createOne(['xp' => 100]);

        // Personnage does NOT have the competence
        static::assertFalse($this->personnageService->canTeachCompetence($personnage, $competence));
    }

    public function testCanTeachCompetenceReturnsFalseWhenCompetenceFamilyHasNoType(): void
    {
        // A CompetenceFamily with no matching type label → getCompetenceFamilyType() returns null
        // → hasCompetenceLevel(null, ...) → false
        $level = LevelFactory::createOne(['index' => 3]);
        $family = CompetenceFamilyFactory::createOne(['label' => 'Unknown Family Type XYZ']);
        $competence = CompetenceFactory::createOne(['competenceFamily' => $family, 'level' => $level]);

        $personnage = PersonnageFactory::createOne(['xp' => 100]);
        // Add the competence to the personnage (isKnownCompetence will return true)
        $personnage->addCompetence($competence);

        // hasCompetenceLevel(null, ...) → false even though personnage knows the competence
        static::assertFalse($this->personnageService->canTeachCompetence($personnage, $competence));
    }
}
