<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\User;
use App\Enum\Role;
use App\Repository\CompetenceFamilyRepository;
use App\Repository\DomaineRepository;
use App\Repository\EspeceRepository;
use App\Repository\GroupeGnRepository;
use App\Repository\IngredientRepository;
use App\Repository\ItemRepository;
use App\Repository\LangueRepository;
use App\Repository\LevelRepository;
use App\Repository\LoiRepository;
use App\Repository\PersonnageRepository;
use App\Repository\ReligionRepository;
use App\Repository\RessourceRepository;
use App\Repository\SortRepository;
use App\Repository\TechnologieRepository;
use App\Service\CompetenceService;
use App\Service\ConditionsService;
use App\Service\DataFormatterService;
use App\Service\GroupeService;
use App\Service\PersonnageRessourceService;
use App\Service\PersonnageService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Tests unitaires de l'exemption "staff" sur la limite de personnages.
 *
 * isStaff() et la branche d'exemption de canCreatePersonnage() ne dépendent
 * que de Security : on les teste en isolation avec un Security mocké, sans DB.
 */
#[Group('unit')]
class PersonnageServiceStaffTest extends TestCase
{
    /**
     * @param list<string> $grantedRoles rôles globaux accordés à l'utilisateur courant
     */
    private function makeService(array $grantedRoles, ?EntityManagerInterface $entityManager = null, ?PersonnageRepository $personnageRepository = null): PersonnageService
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => \in_array($attribute, $grantedRoles, true));

        return new PersonnageService(
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
            $this->createStub(ValidatorInterface::class),
            $this->createStub(CompetenceService::class),
            $this->createStub(GroupeService::class),
            $security,
            $this->createStub(ConditionsService::class),
            $this->createStub(DataFormatterService::class),
            $this->createStub(LoggerInterface::class),
            new PersonnageRessourceService(
                $this->createStub(ConditionsService::class),
                $this->createStub(GroupeService::class),
                $this->createStub(IngredientRepository::class),
                $this->createStub(ItemRepository::class),
                $this->createStub(RessourceRepository::class),
                $this->createStub(EntityManagerInterface::class),
            ),
            $personnageRepository ?? $this->createStub(PersonnageRepository::class),
            $this->createStub(ReligionRepository::class),
            $this->createStub(LevelRepository::class),
            $this->createStub(GroupeGnRepository::class),
            $this->createStub(LangueRepository::class),
            $this->createStub(CompetenceFamilyRepository::class),
            $this->createStub(DomaineRepository::class),
            $this->createStub(SortRepository::class),
            $this->createStub(TechnologieRepository::class),
            $this->createStub(EspeceRepository::class),
            $this->createStub(LoiRepository::class),
        );
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function staffRolesProvider(): array
    {
        return [
            'admin' => [Role::ADMIN->value],
            'orga' => [Role::ORGA->value],
            'scenariste' => [Role::SCENARISTE->value],
            'gestion' => [Role::GESTION->value],
        ];
    }

    #[DataProvider('staffRolesProvider')]
    public function testIsStaffTrueForStaffRoles(string $role): void
    {
        static::assertTrue($this->makeService([$role])->isStaff());
    }

    public function testIsStaffFalseForRegularUser(): void
    {
        static::assertFalse($this->makeService([Role::USER->value])->isStaff());
    }

    public function testCanCreatePersonnageStaffBypassesLimitWithoutHittingDatabase(): void
    {
        // La base ne doit JAMAIS être sollicitée : le staff sort avant le comptage.
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(static::never())->method(static::anything());
        $personnageRepository = $this->createMock(PersonnageRepository::class);
        $personnageRepository->expects(static::never())->method(static::anything());

        $service = $this->makeService([Role::SCENARISTE->value], $entityManager, $personnageRepository);

        static::assertTrue($service->canCreatePersonnage(new User()));
    }
}
