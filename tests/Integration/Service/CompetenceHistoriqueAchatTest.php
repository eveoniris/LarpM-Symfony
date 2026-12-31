<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Competence;
use App\Entity\ExperienceUsage;
use App\Entity\Personnage;
use App\Entity\PersonnageApprentissage;
use App\Entity\PersonnageTrigger;
use App\Entity\RenommeHistory;
use App\Service\CompetenceService;
use App\Service\ConditionsService;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\PersonnageFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tout ce qu'un achat de compétence produit est rattaché à sa ligne d'historique, pour pouvoir la défaire ensuite.
 */
#[Group('integration')]
final class CompetenceHistoriqueAchatTest extends KernelTestCase
{
    private CompetenceService $competenceService;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->competenceService = static::getContainer()->get(CompetenceService::class);
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    /** @return array<string, array{string, int}> */
    public static function famillesADeclencheursProvider(): array
    {
        return [
            'règles de déclencheurs' => ['Alchimie', 2],
            'Littérature' => ['Littérature', 2],
        ];
    }

    #[DataProvider('famillesADeclencheursProvider')]
    public function testLesDeclencheursSontLiesALAchat(string $famille, int $nombre): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 1000]);

        $this->acheter($personnage, $this->competence($famille), 0);

        $usage = $this->usages($personnage)[0];
        $triggers = $this->trouver(PersonnageTrigger::class, $personnage);
        static::assertCount($nombre, $triggers);
        foreach ($triggers as $trigger) {
            static::assertSame($usage->getId(), $trigger->getExperienceUsage()?->getId());
        }
    }

    public function testLaRenommeeEstLieeALAchat(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 1000]);

        $this->acheter($personnage, $this->competence('Noblesse'), 0);

        $usage = $this->usages($personnage)[0];
        $historiques = $this->trouver(RenommeHistory::class, $personnage);
        static::assertCount(1, $historiques);
        static::assertSame($usage->getId(), $historiques[0]->getExperienceUsage()?->getId());
    }

    public function testLApprentissageConsommeEstLieALAchat(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 1000]);
        $competence = $this->competence('Artisanat');
        $apprentissage = new PersonnageApprentissage();
        $apprentissage->setPersonnage($personnage);
        $apprentissage->setEnseignant($personnage);
        $apprentissage->setCompetence($competence);
        $this->em->persist($apprentissage);
        $this->em->flush();
        $this->em->refresh($personnage);

        $this->acheter($personnage, $competence, 5);

        $usage = $this->usages($personnage)[0];
        $apprentissages = $this->trouver(PersonnageApprentissage::class, $personnage);
        static::assertCount(1, $apprentissages);
        static::assertNotNull($apprentissages[0]->getDateUsage());
        static::assertSame($usage->getId(), $apprentissages[0]->getExperienceUsage()?->getId());
    }

    public function testChaqueAchatGardeSesPropresEffets(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 1000]);

        $this->acheter($personnage, $this->competence('Alchimie'), 0);
        $this->acheter($personnage, $this->competence('Littérature'), 0);

        $usages = $this->usages($personnage);
        static::assertCount(2, $usages);
        $liens = array_map(static fn (PersonnageTrigger $trigger): ?int => $trigger->getExperienceUsage()?->getId(), $this->trouver(PersonnageTrigger::class, $personnage));
        static::assertSame([$usages[0]->getId(), $usages[0]->getId(), $usages[1]->getId(), $usages[1]->getId()], $liens);
    }

    public function testUneRenommeeAjouteeApresUnAchatNEstPasLiee(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 1000]);
        $service = $this->acheter($personnage, $this->competence('Noblesse'), 0);

        $service->addRenomme(1, 'Hors achat');
        $this->em->flush();

        $historiques = $this->trouver(RenommeHistory::class, $personnage);
        static::assertCount(2, $historiques);
        static::assertNull($historiques[1]->getExperienceUsage());
    }

    public function testLeLienEstOublieQuandUnBonusEchoue(): void
    {
        $container = static::getContainer();
        // phpcs:ignore PSR12.Classes.AnonClassDeclaration.SpaceAfterKeyword -- mago format impose la forme sans espace
        $service = new class($this->em, $container->get(UrlGeneratorInterface::class), $container->get(Security::class), $container->get(ConditionsService::class)) extends CompetenceService {
            public function canGetBonus(): bool
            {
                return true;
            }

            protected function give(): void
            {
                throw new RuntimeException('Bonus en échec');
            }
        };
        $personnage = PersonnageFactory::createOne(['xp' => 1000]);

        try {
            $service->setCompetence($this->competence('Artisanat'))->setPersonnage($personnage)->addCompetence(0);
            static::fail('Le bonus devait échouer');
        } catch (RuntimeException $exception) {
            static::assertSame('Bonus en échec', $exception->getMessage());
        }

        $service->addRenomme(1, 'Hors achat');
        $this->em->flush();

        $historiques = $this->trouver(RenommeHistory::class, $personnage);
        static::assertCount(1, $historiques);
        static::assertNull($historiques[0]->getExperienceUsage());
    }

    private function competence(string $famille): Competence
    {
        return CompetenceFactory::createOne([
            'competenceFamily' => CompetenceFamilyFactory::createOne(['label' => $famille]),
            'level' => LevelFactory::findOrCreate(['index' => 1]),
        ]);
    }

    private function acheter(Personnage $personnage, Competence $competence, int $cout): CompetenceService
    {
        $service = $this->competenceService->getCompetenceService($competence)->setPersonnage($personnage);
        $service->addCompetence($cout);
        static::assertFalse($service->hasErrors());
        $this->em->flush();

        return $service;
    }

    /** @return list<ExperienceUsage> */
    private function usages(Personnage $personnage): array
    {
        return $this->trouver(ExperienceUsage::class, $personnage);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return list<T>
     */
    private function trouver(string $classe, Personnage $personnage): array
    {
        return $this->em->getRepository($classe)->findBy(['personnage' => $personnage->getId()], ['id' => 'ASC']);
    }
}
