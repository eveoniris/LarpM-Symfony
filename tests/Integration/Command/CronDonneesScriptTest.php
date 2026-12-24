<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Tests\Support\NonNull;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Commandes lancées par le cron quotidien (traitement des demandes, purge des exports) sur une base sans demande.
 */
#[Group('integration')]
class CronDonneesScriptTest extends KernelTestCase
{
    use NonNull;

    private function commande(string $nom): CommandTester
    {
        self::bootKernel();

        return new CommandTester((new Application(self::nonNull(self::$kernel)))->find($nom));
    }

    public function testTraiterAvecApplySansDemande(): void
    {
        $commande = $this->commande('app:donnees:traiter');

        $code = $commande->execute(['--apply' => true]);

        static::assertSame(Command::SUCCESS, $code);
        static::assertStringContainsString('Aucune demande à traiter.', $commande->getDisplay());
        static::assertStringContainsString('Rappels de nettoyage envoyés aux scénaristes : 0.', $commande->getDisplay());
    }

    public function testTraiterEnSimulationSansDemande(): void
    {
        $commande = $this->commande('app:donnees:traiter');

        $code = $commande->execute([]);

        static::assertSame(Command::SUCCESS, $code);
        static::assertStringContainsString('Aucune demande à traiter.', $commande->getDisplay());
    }

    public function testPurgerExportsAvecApplySansExport(): void
    {
        $commande = $this->commande('app:donnees:purger-exports');

        $code = $commande->execute(['--apply' => true]);

        static::assertSame(Command::SUCCESS, $code);
        static::assertStringContainsString('0 export(s) expiré(s) supprimé(s).', $commande->getDisplay());
    }

    public function testPurgerExportsEnSimulationSansExport(): void
    {
        $commande = $this->commande('app:donnees:purger-exports');

        $code = $commande->execute([]);

        static::assertSame(Command::SUCCESS, $code);
        static::assertStringContainsString('Simulation', $commande->getDisplay());
    }

    public function testTraiterRefuseUneDateInvalide(): void
    {
        $commande = $this->commande('app:donnees:traiter');

        $code = $commande->execute(['--now' => 'pas-une-date']);

        static::assertSame(Command::INVALID, $code);
    }
}
