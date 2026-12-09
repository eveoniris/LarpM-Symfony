<?php

declare(strict_types=1);

namespace App\Tests\Unit\Controller;

use App\Controller\AbstractController;
use App\Enum\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Règles du tableau $can transmis aux templates (isAdmin, canRead, canWrite...).
 */
final class AbstractControllerCanTest extends TestCase
{
    public function testParDefautToutEstRefuse(): void
    {
        $can = $this->getCan($this->controleur(false));

        foreach ($can as $cle => $valeur) {
            self::assertFalse($valeur, $cle);
        }
        self::assertCount(7, $can);
    }

    public function testLeRoleAdminOuvreToutesLesCles(): void
    {
        $can = $this->getCan($this->controleur(true));

        self::assertNotContains(false, $can);
    }

    public function testLaCleIsAdminOuvreToutesLesCles(): void
    {
        $controleur = $this->controleur(false);
        $controleur->setCan(AbstractController::IS_ADMIN, true);

        self::assertNotContains(false, $this->getCan($controleur));
        self::assertTrue($controleur->can(AbstractController::CAN_READ_SECRET));
    }

    /** @return iterable<string, array{string}> */
    public static function clesDonnantLaLecture(): iterable
    {
        yield 'membre' => [AbstractController::IS_MEMBRE];
        yield 'écriture' => [AbstractController::CAN_WRITE];
        yield 'lecture privée' => [AbstractController::CAN_READ_PRIVATE];
    }

    #[DataProvider('clesDonnantLaLecture')]
    public function testCertainesClesDonnentLaLecture(string $cle): void
    {
        $controleur = $this->controleur(false);
        $controleur->setCan($cle, true);
        $can = $this->getCan($controleur);

        self::assertTrue($can[AbstractController::CAN_READ]);
        self::assertFalse($can[AbstractController::IS_ADMIN]);
        self::assertFalse($can[AbstractController::CAN_MANAGE]);
    }

    public function testLaLectureSecreteEtLaGestionNeDonnentPasLaLecture(): void
    {
        $controleur = $this->controleur(false);
        $controleur->setCan(AbstractController::CAN_READ_SECRET, true);
        $controleur->setCan(AbstractController::CAN_MANAGE, true);

        self::assertFalse($controleur->can(AbstractController::CAN_READ));
    }

    public function testLesValeursPasseesEnArgumentNeModifientPasLEtat(): void
    {
        $controleur = $this->controleur(false);
        $can = $this->getCan($controleur, [AbstractController::CAN_WRITE => true]);

        self::assertTrue($can[AbstractController::CAN_READ]);
        self::assertFalse($controleur->can(AbstractController::CAN_WRITE));
    }

    public function testUneCleInconnueEstRefusee(): void
    {
        self::assertFalse($this->controleur(true)->can('inconnue'));
    }

    public function testLoadGrantedAccessPoseIsAdminPourUnAdmin(): void
    {
        $admin = $this->controleur(true);
        $admin->loadGrantedAccess();
        $joueur = $this->controleur(false);
        $joueur->loadGrantedAccess();

        self::assertTrue($this->getCan($admin)[AbstractController::IS_ADMIN]);
        self::assertFalse($this->getCan($joueur)[AbstractController::IS_ADMIN]);
    }

    private function controleur(bool $estAdmin): AbstractController
    {
        $verificateur = $this->createStub(AuthorizationCheckerInterface::class);
        $verificateur->method('isGranted')->willReturnCallback(static fn (mixed $attribut): bool => $estAdmin && Role::ADMIN->value === $attribut);
        $conteneur = new Container();
        $conteneur->set('security.authorization_checker', $verificateur);

        // Contrôleur concret sans construire les 13 dépendances du contrôleur de base
        $classe = new class extends AbstractController {
            public function __construct()
            {
            }
        };
        $classe->setContainer($conteneur);

        return $classe;
    }

    /**
     * @param array<string, bool> $valeurs
     *
     * @return array<string, bool>
     */
    private function getCan(AbstractController $controleur, array $valeurs = []): array
    {
        /** @var array<string, bool> */
        return (new \ReflectionMethod($controleur, 'getCan'))->invoke($controleur, $valeurs);
    }
}
