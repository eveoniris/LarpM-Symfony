<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\EspeceBonusSynchronisation;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Rattrapage de la règle « un bonus d'espèce profite à tous ses membres vivants, un retrait vaut pour tous ».
 *
 * Ajoute les bonus manquants aux personnages vivants et retire les bonus d'espèce que l'espèce n'a plus.
 */
#[AsCommand(name: 'app:espece-bonus:synchroniser', description: "Applique les bonus d'espèce à tous les membres vivants et retire les bonus orphelins (simulation par défaut)")]
class EspeceBonusSynchroniser extends Command
{
    public function __construct(
        private readonly EspeceBonusSynchronisation $synchronisation,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Applique réellement les changements (sinon simulation)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $appliquer = true === $input->getOption('apply');

        $bilan = $appliquer ? $this->synchronisation->appliquer() : $this->synchronisation->simuler();

        $io->table(['Action', 'Nombre'], [
            ['Bonus ajoutés à des personnages vivants', $bilan['ajouts']],
            ["Bonus retirés (l'espèce ne les a plus)", $bilan['retraits']],
        ]);

        if (!$appliquer) {
            $io->note("Simulation : rien n'a été écrit. Relancer avec --apply pour enregistrer.");

            return Command::SUCCESS;
        }

        $io->success('Synchronisation des bonus d\'espèce appliquée.');

        return Command::SUCCESS;
    }
}
