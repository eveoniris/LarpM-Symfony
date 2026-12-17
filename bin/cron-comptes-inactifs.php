<?php

declare(strict_types=1);

// Cron OVH : le formulaire n'accepte qu'un fichier PHP sans argument, on fixe donc la commande ici.
// Planification : langage PHP 8.5, fichier larpmanager/bin/cron-comptes-inactifs.php, une fois par jour (le matin).
// Pour écouler plus vite le stock d'alertes du premier passage, il peut tourner toutes les heures : 60 x 24 = 1 440 mails
// par jour au plus, sous la limite d'envoi OVH.
// Purge des comptes inactifs (app:comptes:purger) : mail d'alerte 11 mois après la dernière manifestation pour un compte
// sans état civil ou sans personnage (4 ans 11 mois pour un joueur), puis anonymisation à 12 mois (5 ans), jamais moins
// de 30 jours après l'alerte réussie. Au plus COMPTES_INACTIFS_LOT alertes et anonymisations par passage.
//
// Envoi activé à partir de COMPTES_INACTIFS_DEBUT, après relecture d'une simulation (17/12/2026). Pour revenir à la
// simulation (aucune écriture ni envoi), passer COMPTES_INACTIFS_APPLY à false et redéployer.

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Runtime\RunnerInterface;

const COMPTES_INACTIFS_APPLY = true;

// Aucun envoi ni anonymisation avant cette date : simulation jusque-là.
const COMPTES_INACTIFS_DEBUT = '2026-12-20';

const COMPTES_INACTIFS_LOT = 60;

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return function (array $context): RunnerInterface {
    $application = new Application(new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']));
    $application->setAutoExit(false);

    // Le runtime n'accepte qu'un objet exécutable en retour.
    return new readonly class($application) implements RunnerInterface {
        public function __construct(
            private Application $application,
        ) {
        }

        public function run(): int
        {
            return $this->application->run(new ArrayInput([
                'command' => 'app:comptes:purger',
                '--apply' => COMPTES_INACTIFS_APPLY && date('Y-m-d') >= COMPTES_INACTIFS_DEBUT,
                '--lot' => COMPTES_INACTIFS_LOT,
                '--no-interaction' => true,
            ]), new ConsoleOutput());
        }
    };
};
