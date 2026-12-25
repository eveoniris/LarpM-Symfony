<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Tests\Support\NonNull;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

/**
 * app:comptes:purger : simulation par défaut (compteurs et ids, jamais d'email), --apply, options invalides.
 */
#[Group('integration')]
final class ComptesPurgerCommandTest extends KernelTestCase
{
    use NonNull;

    public function testSimulationParDefautPuisApply(): void
    {
        self::bootKernel();
        $db = static::getContainer()->get(Connection::class);
        $user = UserFactory::createOne(['email' => 'inactif-commande@example.com']);
        $db->executeStatement("UPDATE user SET derniere_manifestation_at = '2026-01-01 00:00:00' WHERE id = ?", [$user->getId()]);

        $simulation = $this->tester();
        $simulation->execute(['--now' => '2027-01-01 10:00:00']);

        static::assertSame(Command::SUCCESS, $simulation->getStatusCode());
        static::assertStringContainsString('SIMULATION', $simulation->getDisplay());
        static::assertStringContainsString('1 : ' . $user->getId(), $simulation->getDisplay());
        static::assertStringNotContainsString('inactif-commande@example.com', $simulation->getDisplay());
        static::assertNull($db->fetchOne('SELECT alerte_inactivite_at FROM user WHERE id = ?', [$user->getId()]));
        static::assertSame(0, $this->alertes());

        $apply = $this->tester();
        $apply->execute(['--apply' => true, '--lot' => '5', '--now' => '2027-01-01 10:00:00']);

        static::assertSame(Command::SUCCESS, $apply->getStatusCode());
        static::assertStringContainsString('EXÉCUTION', $apply->getDisplay());
        static::assertStringNotContainsString('inactif-commande@example.com', $apply->getDisplay());
        static::assertSame('2027-01-01 10:00:00', $db->fetchOne('SELECT alerte_inactivite_at FROM user WHERE id = ?', [$user->getId()]));
        static::assertSame(1, $this->alertes());
    }

    public function testOptionsInvalides(): void
    {
        self::bootKernel();

        $lot = $this->tester();
        $lot->execute(['--lot' => '0']);
        static::assertSame(Command::INVALID, $lot->getStatusCode());

        $date = $this->tester();
        $date->execute(['--now' => 'demain']);
        static::assertSame(Command::INVALID, $date->getStatusCode());
    }

    private function tester(): CommandTester
    {
        return new CommandTester((new Application(self::nonNull(self::$kernel)))->find('app:comptes:purger'));
    }

    private function alertes(): int
    {
        return count(array_filter(self::getMailerMessages(), static fn ($message): bool => $message instanceof Email && str_contains((string) $message->getSubject(), 'anonymisé pour inactivité')));
    }
}
