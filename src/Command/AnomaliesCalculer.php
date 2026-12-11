<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\AnomalieType;
use App\Service\AnomalieService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Recalcule les anomalies des personnages vivants (page /anomalies). Lancée chaque jour par bin/cron-purge-logs.php.
 *
 *   php bin/console app:anomalies:calculer            simulation : compteurs par type, rien n'est écrit
 *   php bin/console app:anomalies:calculer --apply    remplace le contenu de la table personnage_anomalie
 */
#[AsCommand(name: 'app:anomalies:calculer', description: 'Recalcule les anomalies des personnages vivants (simulation par défaut)')]
class AnomaliesCalculer extends Command
{
    public function __construct(
        private readonly AnomalieService $anomalies,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Enregistre le résultat dans la table (sinon simulation)')
            ->addOption('personnage', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Limite à un ou plusieurs personnages (id)')
            ->addOption('detail', null, InputOption::VALUE_NONE, 'Liste chaque anomalie');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var list<string> $personnages */
        $personnages = $input->getOption('personnage');
        $ids = [] === $personnages ? null : array_map(intval(...), $personnages);

        $debut = microtime(true);
        $lignes = $this->anomalies->calculer($ids);

        $compteurs = array_fill_keys(array_map(static fn (AnomalieType $type): string => $type->value, AnomalieType::cases()), value: 0);
        foreach ($lignes as $ligne) {
            ++$compteurs[$ligne['code']->value];
        }

        if (true === $input->getOption('detail')) {
            $io->table(['Personnage', 'Code', 'Détail'], array_map(static fn (array $ligne): array => [$ligne['personnage'], $ligne['code']->value, $ligne['detail']], $lignes));
        }
        $io->table(['Code', 'Anomalie', 'Personnages'], array_map(static fn (AnomalieType $type): array => [$type->value, $type->label(), $compteurs[$type->value]], AnomalieType::cases()));
        $io->writeln(\sprintf('%d anomalie(s) calculée(s) en %.1f s.', \count($lignes), microtime(true) - $debut));

        if (true !== $input->getOption('apply')) {
            $io->note("Simulation : rien n'a été écrit. Relancer avec --apply pour enregistrer.");

            return Command::SUCCESS;
        }

        $this->anomalies->enregistrer($lignes, $ids);
        $io->success('Table personnage_anomalie mise à jour.');

        return Command::SUCCESS;
    }
}
