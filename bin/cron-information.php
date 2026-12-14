<?php

declare(strict_types=1);

// Cron OVH (toutes les heures), à retirer une fois l'envoi terminé : voir app:information:envoyer.
// La liste et les textes sont déposés à la main dans var/information/ ; sans la liste, ce cron ne fait rien.
// Le lot reste sous la limite quotidienne d'envoi (60 x 24 = 1 440 e-mails par jour).

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Runtime\RunnerInterface;

const INFORMATION_LOT = 60;

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return function (array $context): RunnerInterface {
    $application = new Application(new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']));
    $application->setAutoExit(false);

    return new readonly class($application) implements RunnerInterface {
        public function __construct(
            private Application $application,
        ) {
        }

        public function run(): int
        {
            $dossier = dirname(__DIR__) . '/var/information';
            if (!is_file($dossier . '/comptes.csv')) {
                return 0;
            }

            return $this->application->run(new ArrayInput([
                'command' => 'app:information:envoyer',
                '--liste' => $dossier . '/comptes.csv',
                '--textes' => $dossier,
                '--lot' => INFORMATION_LOT,
                '--apply' => true,
                '--no-interaction' => true,
            ]), new ConsoleOutput());
        }
    };
};
