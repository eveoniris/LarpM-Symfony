<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\ArretWorkerDeploiementSubscriber;
use App\Service\ModeMaintenance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\Worker;

final class ArretWorkerDeploiementSubscriberTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir() . '/maintenance-' . bin2hex(random_bytes(6));
        mkdir($this->dossier . '/var', recursive: true);
    }

    protected function tearDown(): void
    {
        if (is_file($this->dossier . '/var/maintenance.flag')) {
            unlink($this->dossier . '/var/maintenance.flag');
        }

        rmdir($this->dossier . '/var');
        rmdir($this->dossier);
    }

    /** @return iterable<string, array{?int, int}> âge du drapeau en secondes, nombre d'arrêts attendus */
    public static function drapeaux(): iterable
    {
        yield 'pas de drapeau' => [null, 0];
        yield 'déploiement en cours' => [0, 1];
        yield 'drapeau périmé' => [3600, 0];
    }

    #[DataProvider('drapeaux')]
    public function testArretDuWorker(?int $age, int $arrets): void
    {
        if (null !== $age) {
            touch($this->dossier . '/var/maintenance.flag', time() - $age);
        }

        $worker = $this->createMock(Worker::class);
        $worker->expects(self::exactly($arrets))->method('stop');

        (new ArretWorkerDeploiementSubscriber(new ModeMaintenance($this->dossier)))
            ->onWorkerRunning(new WorkerRunningEvent($worker, true));
    }
}
