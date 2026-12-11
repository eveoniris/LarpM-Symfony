<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Personnage;
use App\Entity\Priere;
use App\Entity\Sphere;
use App\Enum\CompetenceFamilyType;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\PersonnageFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:prieres:corriger --ajouter-pretrise : un personnage qui a des prières sans Prêtrise reçoit la Prêtrise (payée
 * en XP) puis perd ses prières hors religion Fervent/Fanatique ; sans assez d'XP, il est signalé et rien ne change.
 */
#[Group('integration')]
final class PrieresCorrigerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private CommandTester $commande;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->commande = new CommandTester((new Application($kernel))->find('app:prieres:corriger'));

        $famille = CompetenceFamilyFactory::createOne(['label' => 'Prêtrise']);
        CompetenceFactory::createOne([
            'competenceFamily' => $famille,
            'level' => LevelFactory::createOne(['index' => 1, 'cout' => 5, 'cout_favori' => 5, 'cout_meconu' => 5]),
        ]);
    }

    public function testAjouterPretriseEtRetraitsSeulsSontRefuses(): void
    {
        $code = $this->commande->execute(['--ajouter-pretrise' => true, '--retraits-seuls' => true]);

        static::assertSame(Command::INVALID, $code);
    }

    public function testLaPretriseEstAcheteePuisLesPrieresHorsReligionRetirees(): void
    {
        $personnage = $this->avecPriere(PersonnageFactory::createOne(['xp' => 20]));

        $this->commande->execute(['--ajouter-pretrise' => true, '--apply' => true, '--personnage' => (string) $personnage->getId()]);

        $relu = $this->relire($personnage);
        static::assertTrue($this->aPretrise($relu));
        static::assertSame(15, $relu->getXp());
        static::assertCount(0, $relu->getPrieres());
    }

    public function testSansAssezDXpLeJoueurEstSignaleEtGardeSesPrieres(): void
    {
        $personnage = $this->avecPriere(PersonnageFactory::createOne(['xp' => 1]));

        $this->commande->execute(['--ajouter-pretrise' => true, '--apply' => true, '--personnage' => (string) $personnage->getId()]);

        static::assertStringContainsString('anomalie', $this->commande->getDisplay());
        $relu = $this->relire($personnage);
        static::assertFalse($this->aPretrise($relu));
        static::assertSame(1, $relu->getXp());
        static::assertCount(1, $relu->getPrieres());
    }

    private function avecPriere(Personnage $personnage): Personnage
    {
        $sphere = (new Sphere())->setLabel('Sphère test');
        $priere = (new Priere())
            ->setLabel('Prière test')
            ->setNiveau(1)
            ->setSphere($sphere);
        $this->em->persist($sphere);
        $this->em->persist($priere);
        $priere->addPersonnage($personnage);
        $this->em->flush();

        return $personnage;
    }

    private function relire(Personnage $personnage): Personnage
    {
        $id = $personnage->getId();
        $this->em->clear();
        $relu = $this->em->find(Personnage::class, $id);
        static::assertNotNull($relu);

        return $relu;
    }

    private function aPretrise(Personnage $personnage): bool
    {
        foreach ($personnage->getCompetences() as $competence) {
            if (CompetenceFamilyType::PRIESTHOOD === $competence->getCompetenceFamily()?->getCompetenceFamilyType()) {
                return true;
            }
        }

        return false;
    }
}
