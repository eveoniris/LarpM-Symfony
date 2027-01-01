<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Rgpd\EmpruntsStockService;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Rétention des coordonnées des emprunteurs de matériel (RGPD), voir EmpruntsStockService pour les règles.
 *
 * Simulation par défaut (aucune écriture), --apply pour appliquer. Lancée chaque jour par bin/cron-purge-logs.php :
 *   php bin/console app:stock:purger-emprunts --apply
 */
#[AsCommand(name: 'app:stock:purger-emprunts', description: 'Efface les coordonnées des emprunteurs de matériel 12 mois après la fin de la relation (simulation par défaut)')]
final class PurgerEmpruntsStock extends Command
{
    public function __construct(
        private readonly EmpruntsStockService $service,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Appliquer les effacements (simulation par défaut)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $appliquer = (bool) $input->getOption('apply');
        $bilan = $this->service->purger(new DateTimeImmutable(), $appliquer);

        $io->definitionList(
            ['Mode' => $appliquer ? 'APPLIQUÉ' : 'SIMULATION (ajouter --apply pour appliquer)'],
            ['Demandes anonymisées' => (string) $bilan['demandes']],
            ['Dossiers anonymisés' => (string) $bilan['dossiers']],
            ['Pièces d’identité effacées' => (string) $bilan['pieces_identite']],
            ['Noms libres de responsables effacés' => (string) $bilan['responsables']],
        );

        return Command::SUCCESS;
    }
}
