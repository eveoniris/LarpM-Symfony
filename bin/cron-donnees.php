<?php

declare(strict_types=1);

// Cron OVH : le formulaire n'accepte qu'un fichier PHP sans argument, on fixe donc les commandes ici.
// Planification : langage PHP 8.5, fichier larpmanager/bin/cron-donnees.php, une fois par jour (de préférence le matin).
// Traite les demandes de données personnelles (page « Mes données ») : exécute les effacements et désactivations confirmés
// une fois le délai de rétractation de 24 h passé, relance les demandes suspendues (participation à venir, héritier), envoie
// les rapports et les rappels aux scénaristes, puis supprime les fichiers d'export dont le lien a expiré. Le code retour
// est le plus élevé des commandes.
// Pour une simulation (aucune écriture, aucun mail), mettre DONNEES_APPLY à false.

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Runtime\RunnerInterface;

const DONNEES_APPLY = true;

const DONNEES_COMMANDS = ['app:donnees:traiter', 'app:donnees:purger-exports'];

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return function (array $context): RunnerInterface {
    $application = new Application(new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']));
    $application->setAutoExit(false);

    // Le runtime n'accepte qu'un objet exécutable en retour : ce runner enchaîne les commandes.
    return new readonly class($application) implements RunnerInterface {
        public function __construct(
            private Application $application,
        ) {
        }

        public function run(): int
        {
            $exitCode = 0;
            foreach (DONNEES_COMMANDS as $command) {
                $input = new ArrayInput(['command' => $command, '--apply' => DONNEES_APPLY, '--no-interaction' => true]);
                $exitCode = max($exitCode, $this->application->run($input, new ConsoleOutput()));
            }

            return $exitCode;
        }
    };
};
