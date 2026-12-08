<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Gn;
use App\Repository\GnRepository;
use App\Service\PersonnageVerrouillageGnService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:gn-lock-give-renomme', description: 'Donne la renommée de GN des nobles experts (une seule fois par GN)')]
class GnLockGiveRenomme extends Command
{
    use GnArgumentTrait;

    public function __construct(
        private readonly PersonnageVerrouillageGnService $verrouillageGnService,
        private readonly GnRepository $gnRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('gn', InputArgument::OPTIONAL, 'Id du GN (par défaut : le prochain GN)')
            ->addArgument('renomme', InputArgument::OPTIONAL, 'Points de renommée à donner', default: '2');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Attribution des points de renommée');

        $points = $this->entierPositif($input, 'renomme');
        if (null === $points) {
            $io->error('La renommée doit être un entier positif.');

            return Command::FAILURE;
        }

        $gn = $this->resoudreGn($input, $io, $this->gnRepository, static fn (GnRepository $repository): ?Gn => $repository->findNext());
        if (!$gn instanceof Gn) {
            return Command::FAILURE;
        }

        $gains = 0;
        iterator_to_array($this->verrouillageGnService->lockGnGiveNoblityGnRenomme($gn, $points, onGain: static function () use (&$gains): void {
            ++$gains;
        }), preserve_keys: false);

        $io->success(\sprintf('%d personnage(s) ont reçu %d point(s) de renommée.', $gains, $points));

        return Command::SUCCESS;
    }
}
