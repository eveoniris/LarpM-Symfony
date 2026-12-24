<?php

declare(strict_types=1);

namespace App\Command;

use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Purge des journaux applicatifs et CSP de var/log non écrits depuis plus de 31 jours.
 * error_acces.log est purgé ligne par ligne par app:acces-log:purger.
 * Simulation par défaut, --apply pour appliquer (voir bin/cron-purge-logs.php).
 */
#[AsCommand(name: 'app:journaux:purger', description: 'Supprime les journaux applicatifs et CSP de plus de 31 jours')]
final class PurgerJournaux extends Command
{
    private const int DEFAULT_JOURS = 31;

    /** Fichiers datés, et anciens fichiers sans date laissés par l'écriture sans rotation. */
    private const string MOTIF = '/^(prod|csp)(-\d{4}-\d{2}-\d{2})?\.log$/';

    public function __construct(
        #[Autowire('%kernel.logs_dir%')]
        private readonly string $logsDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Appliquer la suppression (simulation par défaut)')
            ->addOption('jours', null, InputOption::VALUE_REQUIRED, 'Âge en jours au-delà duquel le fichier est supprimé', (string) self::DEFAULT_JOURS);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $jours = (int) $input->getOption('jours');
        if ($jours < 1) {
            $io->error('Le nombre de jours doit être supérieur ou égal à 1.');

            return Command::INVALID;
        }

        $apply = (bool) $input->getOption('apply');
        $limite = (new DateTimeImmutable(\sprintf('-%d days', $jours)))->getTimestamp();
        $nombre = 0;
        $fichiers = glob($this->logsDir . '/*.log');
        foreach (false === $fichiers ? [] : $fichiers as $fichier) {
            if (1 !== preg_match(self::MOTIF, basename($fichier)) || filemtime($fichier) >= $limite) {
                continue;
            }

            if ($apply && !unlink($fichier)) {
                $io->error(\sprintf('Suppression impossible : %s', basename($fichier)));

                return Command::FAILURE;
            }

            ++$nombre;
        }

        $io->success(\sprintf('%d fichier(s) %s (plus de %d jours).', $nombre, $apply ? 'supprimé(s)' : 'à supprimer (simulation)', $jours));

        return Command::SUCCESS;
    }
}
