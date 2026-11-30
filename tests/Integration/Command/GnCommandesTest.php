<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\CompetenceFamily;
use App\Entity\Gn;
use App\Entity\Groupe;
use App\Entity\Personnage;
use App\Enum\CompetenceFamilyType;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Commandes de gestion d'un GN (verrouillage, déverrouillage, XP de participation, gains de compétence) :
 * un id de GN inconnu est refusé sans toucher à un autre GN, les arguments numériques passés en texte sont acceptés.
 * Les règles appliquées sont testées par leurs services (GnVerrouillageTest, XpParticipationHandlerTest...).
 */
#[Group('integration')]
final class GnCommandesTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function commandesAvecGn(): iterable
    {
        yield 'gn-lock' => ['app:gn-lock', []];
        yield 'gn-unlock' => ['app:gn-unlock', []];
        yield 'gn-participation-xp' => ['app:gn-participation-xp', ['xp' => '2']];
        yield 'gn-lock-give-renomme' => ['app:gn-lock-give-renomme', ['renomme' => '2']];
        yield 'gn-lock-give-literature' => ['app:gn-lock-give-literature', []];
    }

    /** @param array<string, string> $arguments */
    #[DataProvider('commandesAvecGn')]
    public function testUnIdDeGnInconnuEstRefuseSansToucherAuGnActif(string $commande, array $arguments): void
    {
        $actif = GnFactory::createOne(['actif' => true]);
        $groupe = GroupeFactory::createOne(['lock' => true]);
        GroupeGnFactory::createOne(['gn' => $actif, 'groupe' => $groupe]);

        $tester = $this->commande($commande);
        $tester->execute(['gn' => '999999999'] + $arguments);

        static::assertSame(Command::FAILURE, $tester->getStatusCode());
        static::assertStringContainsString('GN 999999999 introuvable', $tester->getDisplay());
        $this->em->clear();
        static::assertTrue($this->em->find(Gn::class, $actif->getId())?->getActif());
        static::assertTrue((bool) $this->em->find(Groupe::class, $groupe->getId())?->getLock());
    }

    public function testGnLockVerrouilleCommeLeBouton(): void
    {
        $gn = GnFactory::createOne();
        $groupe = GroupeFactory::createOne(['lock' => false]);
        GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe]);

        $tester = $this->commande('app:gn-lock');
        $tester->execute(['gn' => (string) $gn->getId()]);

        $tester->assertCommandIsSuccessful();
        static::assertStringContainsString('verrouillé', $tester->getDisplay());
        $this->em->clear();
        static::assertTrue((bool) $this->em->find(Groupe::class, $groupe->getId())?->getLock());
    }

    public function testGnUnlockDeverrouilleEtDesactiveLeGnVise(): void
    {
        $gn = GnFactory::createOne(['actif' => true]);
        $groupe = GroupeFactory::createOne(['lock' => true]);
        GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $groupe]);

        $tester = $this->commande('app:gn-unlock');
        $tester->execute(['gn' => (string) $gn->getId()]);

        $tester->assertCommandIsSuccessful();
        $this->em->clear();
        static::assertFalse($this->em->find(Gn::class, $gn->getId())?->getActif());
        static::assertFalse((bool) $this->em->find(Groupe::class, $groupe->getId())?->getLock());
    }

    public function testLXpDeParticipationAccepteUnMontantEnArgumentEtNeDonneQuUneFois(): void
    {
        $gn = GnFactory::createOne();
        $personnage = PersonnageFactory::createOne(['xp' => 10]);
        ParticipantFactory::createOne(['gn' => $gn, 'personnage' => $personnage, 'user' => UserFactory::new()]);

        $tester = $this->commande('app:gn-participation-xp');
        $tester->execute(['gn' => (string) $gn->getId(), 'xp' => '3']);

        $tester->assertCommandIsSuccessful();
        static::assertStringContainsString('3 XP donnés, 1 gain(s) enregistré(s)', $tester->getDisplay());

        // Relance, même avec un autre montant : l'XP de participation n'est donnée qu'une fois par GN.
        $tester->execute(['gn' => (string) $gn->getId(), 'xp' => '3']);
        static::assertStringContainsString('0 gain(s) enregistré(s)', $tester->getDisplay());
        $tester->execute(['gn' => (string) $gn->getId(), 'xp' => '5']);
        static::assertStringContainsString('0 gain(s) enregistré(s)', $tester->getDisplay());
        $this->em->clear();
        static::assertSame(13, $this->em->find(Personnage::class, $personnage->getId())?->getXp());
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function montantsInvalides(): iterable
    {
        yield 'XP nulle' => ['app:gn-participation-xp', ['xp' => '0']];
        yield 'XP négative' => ['app:gn-participation-xp', ['xp' => '-2']];
        yield 'renommée en lettres' => ['app:gn-lock-give-renomme', ['renomme' => 'deux']];
    }

    /** @param array<string, string> $arguments */
    #[DataProvider('montantsInvalides')]
    public function testUnMontantInvalideEstRefuse(string $commande, array $arguments): void
    {
        $gn = GnFactory::createOne();

        $tester = $this->commande($commande);
        $tester->execute(['gn' => (string) $gn->getId()] + $arguments);

        static::assertSame(Command::FAILURE, $tester->getStatusCode());
        static::assertStringContainsString('entier positif', $tester->getDisplay());
    }

    public function testLesGainsDeCompetenceAnnoncentLeNombreDePersonnagesServis(): void
    {
        $gn = GnFactory::createOne();
        // Un noble expert inscrit (la famille est reconnue par son id fixe).
        $noblesse = CompetenceFamilyType::NOBILITY->getId();
        $this->em->getConnection()->insert('competence_family', ['id' => $noblesse, 'label' => 'Noblesse', 'discr' => 'extended']);
        $noble = PersonnageFactory::createOne();
        $competence = CompetenceFactory::createOne(['competenceFamily' => $this->em->find(CompetenceFamily::class, $noblesse), 'level' => LevelFactory::findOrCreate(['index' => 3])]);
        $competence->addPersonnage($noble);
        $noble->addCompetence($competence);
        ParticipantFactory::createOne(['gn' => $gn, 'personnage' => $noble, 'user' => UserFactory::new()]);

        $renommee = $this->commande('app:gn-lock-give-renomme');
        $renommee->execute(['gn' => (string) $gn->getId(), 'renomme' => '4']);
        $renommee->assertCommandIsSuccessful();
        static::assertStringContainsString('1 personnage(s) ont reçu 4 point(s) de renommée', $renommee->getDisplay());

        // Relance : déjà servi pour ce GN.
        $renommee->execute(['gn' => (string) $gn->getId(), 'renomme' => '4']);
        static::assertStringContainsString('0 personnage(s) ont reçu 4 point(s) de renommée', $renommee->getDisplay());

        $litterature = $this->commande('app:gn-lock-give-literature');
        $litterature->execute(['gn' => (string) $gn->getId()]);
        $litterature->assertCommandIsSuccessful();
        static::assertStringContainsString('0 personnage(s) ont reçu leurs choix de Littérature', $litterature->getDisplay());
    }

    private function commande(string $nom): CommandTester
    {
        static::assertNotNull(self::$kernel);

        return new CommandTester((new Application(self::$kernel))->find($nom));
    }
}
