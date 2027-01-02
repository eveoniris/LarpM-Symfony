<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\StockSauvegardeService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Efface les sauvegardes du stock de plus de 6 mois (faites avant chaque suppression en masse).
 *
 * Simulation par défaut, --apply pour appliquer. Lancée chaque jour par bin/cron-purge-logs.php :
 *   php bin/console app:stock:purger-sauvegardes --apply
 */
#[AsCommand(name: 'app:stock:purger-sauvegardes', description: 'Efface les sauvegardes du stock de plus de 6 mois (simulation par défaut)')]
final class PurgerSauvegardesStock extends Command
{
    public function __construct(
        private readonly StockSauvegardeService $sauvegardes,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Effacer réellement (simulation par défaut)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $appliquer = (bool) $input->getOption('apply');
        $nombre = $this->sauvegardes->purger(new \DateTimeImmutable(), $appliquer);
        (new SymfonyStyle($input, $output))->definitionList(['Mode' => $appliquer ? 'APPLIQUÉ' : 'SIMULATION (ajouter --apply pour appliquer)'], ['Sauvegardes du stock effacées' => (string) $nombre]);

        return Command::SUCCESS;
    }
}
