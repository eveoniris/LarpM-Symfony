<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Rgpd\ExportLienService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Supprime les zips d'export de données personnelles dont le lien a expiré.
 *
 * Simulation par défaut (aucune écriture), --apply pour appliquer. À lancer chaque jour en cron :
 *   php bin/console app:donnees:purger-exports --apply
 */
#[AsCommand(name: 'app:donnees:purger-exports', description: "Supprime les fichiers d'export de données personnelles dont le lien a expiré")]
final class PurgerExportsDonnees extends Command
{
    public function __construct(
        private readonly ExportLienService $exports,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Appliquer les suppressions (simulation par défaut)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');

        $nombre = $this->exports->purgerExpires(appliquer: $apply);

        if (!$apply) {
            $io->note(sprintf('Simulation : %d export(s) expiré(s) seraient supprimés. Relancez avec --apply.', $nombre));

            return Command::SUCCESS;
        }

        $io->success(sprintf('%d export(s) expiré(s) supprimé(s).', $nombre));

        return Command::SUCCESS;
    }
}
