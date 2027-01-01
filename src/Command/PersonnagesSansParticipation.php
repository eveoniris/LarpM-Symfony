<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\PersonnageRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Liste les personnages vivants liés à aucune participation (principal, relève ou substitution),
 * pour que l'équipe décide de leur sort. Lecture seule.
 *
 *   php bin/console app:personnages:sans-participation
 */
#[AsCommand(name: 'app:personnages:sans-participation', description: 'Liste les personnages vivants sans aucune participation (lecture seule)')]
class PersonnagesSansParticipation extends Command
{
    public function __construct(
        private readonly PersonnageRepository $personnages,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $lignes = $this->personnages->findVivantsSansParticipation();

        $io->table(['Id', 'Personnage', 'Inter-jeu', 'Joueur'], array_map(static fn (array $ligne): array => [
            $ligne['id'],
            $ligne['nom'],
            $ligne['interJeux'] > 0 ? 'oui' : 'non',
            $ligne['joueur'] ?? '-',
        ], $lignes));
        $io->writeln(\sprintf('%d personnage(s) vivant(s) sans participation. Aucune donnée modifiée.', \count($lignes)));

        return Command::SUCCESS;
    }
}
