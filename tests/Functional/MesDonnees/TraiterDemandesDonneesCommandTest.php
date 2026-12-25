<?php

declare(strict_types=1);

namespace App\Tests\Functional\MesDonnees;

use App\Tests\Support\NonNull;
use App\Entity\DemandeDonnees;
use App\Entity\DemandeDonneesScenariste;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('functional')]
final class TraiterDemandesDonneesCommandTest extends KernelTestCase
{
    use NonNull;

    public function testSimulationParDefautPuisApply(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $db = static::getContainer()->get(Connection::class);
        $user = UserFactory::createOne(['etatCivil' => EtatCivilFactory::new(['nom' => 'Dupont'])]);
        $demande = new DemandeDonnees(DemandeDonneesType::DESACTIVATION, str_repeat('a', 64), $user, new DateTimeImmutable('2026-12-14 10:00:00'));
        $em->persist($demande);
        $em->flush();
        $demande->confirmer(new DateTimeImmutable('2026-12-14 10:05:00'));
        $em->flush();

        $application = new Application(self::nonNull(self::$kernel));
        $simulation = new CommandTester($application->find('app:donnees:traiter'));
        $simulation->execute(['--now' => '2026-12-15 12:00:00']);

        static::assertSame(Command::SUCCESS, $simulation->getStatusCode());
        static::assertStringContainsString($demande->getReference(), $simulation->getDisplay());
        static::assertStringContainsString('Simulation', $simulation->getDisplay());
        static::assertSame(1, (int) $db->fetchOne('SELECT isEnabled FROM user WHERE id = ?', [$user->getId()]));
        static::assertCount(0, self::getMailerMessages());

        $apply = new CommandTester($application->find('app:donnees:traiter'));
        $apply->execute(['--apply' => true, '--now' => '2026-12-15 12:00:00']);

        static::assertSame(Command::SUCCESS, $apply->getStatusCode());
        static::assertSame(0, (int) $db->fetchOne('SELECT isEnabled FROM user WHERE id = ?', [$user->getId()]));
        $em->refresh($demande);
        static::assertSame(DemandeDonneesStatut::EXECUTEE, $demande->getStatut());
        static::assertCount(1, self::getMailerMessages());
    }

    public function testDateInvalideRefusee(): void
    {
        self::bootKernel();
        $tester = new CommandTester((new Application(self::nonNull(self::$kernel)))->find('app:donnees:traiter'));

        $tester->execute(['--now' => 'demain']);

        static::assertSame(Command::INVALID, $tester->getStatusCode());
    }

    public function testAucuneDemande(): void
    {
        self::bootKernel();
        $tester = new CommandTester((new Application(self::nonNull(self::$kernel)))->find('app:donnees:traiter'));

        $tester->execute(['--apply' => true, '--now' => '2020-01-01 00:00:00']);

        static::assertSame(Command::SUCCESS, $tester->getStatusCode());
        static::assertStringContainsString('Aucune demande', $tester->getDisplay());
    }

    public function testRappelsDeNettoyageAffiches(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $demande = new DemandeDonnees(DemandeDonneesType::EFFACEMENT_PARTIEL, str_repeat('a', 64), UserFactory::createOne(), new DateTimeImmutable('2026-11-01 10:00:00'));
        $em->persist($demande);
        $em->persist(new DemandeDonneesScenariste($demande, UserFactory::createOne(), 'personnage(s) : #1 Conan ; groupe(s) : aucun', new DateTimeImmutable('2026-11-01 10:00:00')));
        $em->flush();
        $tester = new CommandTester((new Application(self::nonNull(self::$kernel)))->find('app:donnees:traiter'));

        $tester->execute(['--now' => '2026-12-15 10:00:00']);
        static::assertStringContainsString('Rappels de nettoyage à envoyer aux scénaristes : 1', $tester->getDisplay());
        static::assertCount(0, self::getMailerMessages());

        $tester->execute(['--apply' => true, '--now' => '2026-12-15 10:00:00']);
        static::assertStringContainsString('Rappels de nettoyage envoyés aux scénaristes : 1', $tester->getDisplay());
        static::assertCount(1, self::getMailerMessages());

        $tester->execute(['--apply' => true, '--now' => '2026-12-15 10:00:00']);
        static::assertStringContainsString('envoyés aux scénaristes : 0', $tester->getDisplay());
    }
}
