<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Gn;
use App\Repository\GnRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:gn-participation-xp', description: 'Donne l\'XP de participation aux personnages du GN (une seule fois par GN)')]
class GnParticipationXp extends Command
{
    use GnArgumentTrait;

    public function __construct(
        private readonly GnRepository $gnRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('gn', InputArgument::OPTIONAL, 'Id du GN (par défaut : le GN actif)')
            ->addArgument('xp', InputArgument::OPTIONAL, 'XP à donner', default: '2');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $xp = $this->entierPositif($input, 'xp');
        if (null === $xp) {
            $io->error('L\'XP doit être un entier positif.');

            return Command::FAILURE;
        }

        $gn = $this->resoudreGn($input, $io, $this->gnRepository, static fn (GnRepository $repository): ?Gn => $repository->findCurrentActive());
        if (!$gn instanceof Gn) {
            return Command::FAILURE;
        }

        $io->title(\sprintf("Gains d'XP des personnages ayant participé au GN %s", $gn->getLabel()));

        $resultat = $this->gnRepository->giveParticipationXp($gn, $xp);

        $io->success(\sprintf('%d XP donnés, %d gain(s) enregistré(s).', $xp, $resultat->rowCount()));

        return Command::SUCCESS;
    }
}
