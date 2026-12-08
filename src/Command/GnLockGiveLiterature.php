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

#[AsCommand(name: 'app:gn-lock-give-literature', description: 'Donne les choix de sort et de potion de Littérature du GN (une seule fois par GN)')]
class GnLockGiveLiterature extends Command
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
        $this->addArgument('gn', InputArgument::OPTIONAL, 'Id du GN (par défaut : le prochain GN)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Attribution des bonus de compétence Littérature');

        $gn = $this->resoudreGn($input, $io, $this->gnRepository, static fn (GnRepository $repository): ?Gn => $repository->findNext());
        if (!$gn instanceof Gn) {
            return Command::FAILURE;
        }

        $gains = 0;
        iterator_to_array($this->verrouillageGnService->lockGnGiveLiteratureGnBonus($gn, onGain: static function () use (&$gains): void {
            ++$gains;
        }), preserve_keys: false);

        $io->success(\sprintf('%d personnage(s) ont reçu leurs choix de Littérature.', $gains));

        return Command::SUCCESS;
    }
}
