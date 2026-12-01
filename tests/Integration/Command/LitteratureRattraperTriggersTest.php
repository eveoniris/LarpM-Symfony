<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\CompetenceFamily;
use App\Entity\Gn;
use App\Entity\Level;
use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Entity\PersonnageTrigger;
use App\Enum\CompetenceFamilyType;
use App\Enum\LogActionType;
use App\Service\Competence\LitteratureService;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Commande app:litterature:rattraper-triggers : simulation par défaut, création et journal avec --apply, déclencheurs
 * d'achat (sans GN) avec --achats. Le calcul des manquants est couvert par LitteratureTriggerRattrapageTest.
 */
#[Group('integration')]
#[Group('COMP-07')]
final class LitteratureRattraperTriggersTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        // La famille est reconnue par son id (CompetenceFamilyType::getId()), pas par son libellé.
        $this->em->getConnection()->insert('competence_family', ['id' => CompetenceFamilyType::LITERATURE->getId(), 'label' => 'Littérature', 'discr' => 'extended']);
    }

    public function testSansApplyRienNEstCree(): void
    {
        $gn = GnFactory::createOne();
        $lettre = $this->lettre($gn);

        $commande = $this->commande();
        $commande->execute(['gn' => (string) $gn->getId()]);

        static::assertSame(Command::SUCCESS, $commande->getStatusCode());
        static::assertStringContainsString('2 trigger(s) seraient créés', $commande->getDisplay());
        static::assertSame([], $this->declencheurs($lettre));
        static::assertSame(0, $this->journal($lettre));
    }

    /** Un sort et une potion rattachés au GN, journalisés ; relancer ne crée rien de plus. */
    public function testAvecApplyLesDeclencheursSontCreesUneSeuleFois(): void
    {
        $gn = GnFactory::createOne();
        $lettre = $this->lettre($gn);

        $commande = $this->commande();
        $commande->execute(['gn' => (string) $gn->getId(), '--apply' => true]);

        static::assertSame(Command::SUCCESS, $commande->getStatusCode());
        $declencheurs = $this->declencheurs($lettre);
        [$sort, $potion] = LitteratureService::CHOICE_TAGS[Level::NIVEAU_3];
        static::assertEqualsCanonicalizing([$sort, $potion], array_map(static fn (PersonnageTrigger $t): mixed => $t->getTag(), $declencheurs));
        foreach ($declencheurs as $declencheur) {
            static::assertSame($gn->getId(), $declencheur->getGn()?->getId());
        }
        static::assertSame(2, $this->journal($lettre));

        $this->em->clear();
        $commande->execute(['gn' => (string) $gn->getId(), '--apply' => true]);

        static::assertStringContainsString('0 trigger(s) créés', $commande->getDisplay());
        static::assertCount(2, $this->declencheurs($lettre));
    }

    /** Déclencheur d'achat : sans GN, absorbé par le premier GN joué, même pour un personnage non inscrit. */
    public function testAvecAchatsLesDeclencheursNeSontRattachesAAucunGn(): void
    {
        $gn = GnFactory::createOne();
        $nonInscrit = $this->lettre(null);

        $commande = $this->commande();
        $commande->execute(['gn' => (string) $gn->getId(), '--achats' => true, '--apply' => true]);

        static::assertSame(Command::SUCCESS, $commande->getStatusCode());
        $declencheurs = $this->declencheurs($nonInscrit);
        static::assertCount(2, $declencheurs);
        foreach ($declencheurs as $declencheur) {
            static::assertNull($declencheur->getGn());
            static::assertSame(PersonnageTrigger::SOURCE_ACHAT, $declencheur->getSource());
        }
    }

    public function testUneDateDeReferenceInvalideEstRefusee(): void
    {
        $gn = GnFactory::createOne();
        $lettre = $this->lettre($gn);

        $commande = $this->commande();
        $commande->execute(['gn' => (string) $gn->getId(), '--depuis' => '01/12/2026', '--apply' => true]);

        static::assertSame(Command::INVALID, $commande->getStatusCode());
        static::assertSame([], $this->declencheurs($lettre));
    }

    public function testUnGnInconnuEstRefuse(): void
    {
        $commande = $this->commande();
        $commande->execute(['gn' => '999999', '--apply' => true]);

        static::assertSame(Command::INVALID, $commande->getStatusCode());
    }

    /** Personnage avec Littérature initié (niveau 3), inscrit au GN s'il est donné. */
    private function lettre(?Gn $gn): Personnage
    {
        $personnage = PersonnageFactory::createOne();
        $competence = CompetenceFactory::createOne([
            'competenceFamily' => $this->em->find(CompetenceFamily::class, CompetenceFamilyType::LITERATURE->getId()),
            'level' => LevelFactory::findOrCreate(['index' => Level::NIVEAU_3]),
        ]);
        $competence->addPersonnage($personnage);
        $personnage->addCompetence($competence);
        if ($gn instanceof Gn) {
            ParticipantFactory::createOne(['gn' => $gn, 'personnage' => $personnage, 'user' => UserFactory::new()]);
        }
        $this->em->flush();

        return $personnage;
    }

    /** @return list<PersonnageTrigger> */
    private function declencheurs(Personnage $personnage): array
    {
        return array_values($this->em->getRepository(PersonnageTrigger::class)->findBy(['personnage' => $personnage->getId()]));
    }

    private function journal(Personnage $personnage): int
    {
        $entrees = $this->em->getRepository(LogAction::class)->findBy(['type' => LogActionType::TRIGGER_REPARATION]);

        return \count(array_filter($entrees, static fn (LogAction $log): bool => ($log->getData()['personnage_id'] ?? null) === $personnage->getId()));
    }

    private function commande(): CommandTester
    {
        static::assertNotNull(self::$kernel);

        return new CommandTester((new Application(self::$kernel))->find('app:litterature:rattraper-triggers'));
    }
}
