<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Personnage;
use App\Service\PersonnageVieillissementService;
use Doctrine\DBAL\Result;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:vieillir-personnages', description: 'Vieillit les personnages vivants (une fois par GN, sauf force) puis applique la mort de vieillesse')]
class VieillirPersonnages extends Command
{
    use GnArgumentTrait;

    public function __construct(
        private readonly PersonnageVieillissementService $vieillissementService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('year', InputArgument::OPTIONAL, 'Années à ajouter', default: '5')
            ->addArgument('dieage', InputArgument::OPTIONAL, 'Âge de mort de vieillesse sans bonus', default: '60')
            ->addArgument('force', InputArgument::OPTIONAL, 'Relancer le vieillissement s\'il a déjà été fait pour ce GN (1, true, oui)', default: 'false');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Vieillissement des personnages');

        $annees = $this->entierPositif($input, 'year');
        $ageMort = $this->entierPositif($input, 'dieage');
        if (null === $annees || null === $ageMort) {
            $io->error('Les années et l\'âge de mort doivent être des entiers positifs.');

            return Command::FAILURE;
        }
        $force = \in_array(strtolower((string) $input->getArgument('force')), ['1', 'true', 'oui', 'yes'], strict: true);

        $vieillis = null;
        $morts = 0;
        foreach ($this->vieillissementService->vieillirTous($annees, $ageMort, $force) as $result) {
            if ($result instanceof Result) {
                $vieillis = $result->rowCount();
                $output->writeln(\sprintf('%d personnage(s) vieilli(s) de %d ans', $vieillis, $annees));
            } elseif ($result instanceof Personnage && !$result->getVivant()) {
                ++$morts;
                $output->writeln(\sprintf('Le personnage %d est mort de vieillesse', $result->getId()));
            }
        }

        if (null === $vieillis) {
            $io->warning('Vieillissement déjà fait pour ce GN : seules les morts ont été vérifiées (argument force pour relancer).');
        }
        $io->success(\sprintf('Terminé, %d mort(s) de vieillesse.', $morts));

        return Command::SUCCESS;
    }
}
