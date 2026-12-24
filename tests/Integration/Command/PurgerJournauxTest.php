<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Command\PurgerJournaux;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Commande app:journaux:purger : suppression des journaux de plus de 31 jours, dans un dossier temporaire.
 */
#[Group('integration')]
class PurgerJournauxTest extends TestCase
{
    private const array ANCIENS = ['prod.log', 'csp.log', 'prod-2026-01-01.log', 'csp-2026-01-01.log'];
    private const array GARDES = ['prod-2026-12-24.log', 'error_acces.log', 'dev.log'];

    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir() . '/journaux-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->dossier);
        foreach (self::ANCIENS as $nom) {
            touch($this->dossier . '/' . $nom, time() - (40 * 86_400));
        }
        touch($this->dossier . '/prod-2026-12-24.log');
        touch($this->dossier . '/error_acces.log', time() - (40 * 86_400));
        touch($this->dossier . '/dev.log', time() - (40 * 86_400));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossier);
    }

    public function testSimulationNeSupprimeRien(): void
    {
        $tester = new CommandTester(new PurgerJournaux($this->dossier));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        static::assertStringContainsString('4 fichier(s) à supprimer', $tester->getDisplay());
        foreach ([...self::ANCIENS, ...self::GARDES] as $nom) {
            static::assertFileExists($this->dossier . '/' . $nom);
        }
    }

    public function testApplySupprimeLesAnciensJournaux(): void
    {
        $tester = new CommandTester(new PurgerJournaux($this->dossier));
        $tester->execute(['--apply' => true]);

        $tester->assertCommandIsSuccessful();
        foreach (self::ANCIENS as $nom) {
            static::assertFileDoesNotExist($this->dossier . '/' . $nom);
        }
        foreach (self::GARDES as $nom) {
            static::assertFileExists($this->dossier . '/' . $nom);
        }
    }
}
