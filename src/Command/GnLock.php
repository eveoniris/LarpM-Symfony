<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Gn;
use App\Repository\GnRepository;
use App\Service\GnLockService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:gn-lock', description: 'Verrouille le GN comme le bouton de la page du GN : groupes verrouillés, choix par défaut et gains de compétence')]
class GnLock extends Command
{
    use GnArgumentTrait;

    public function __construct(
        private readonly GnRepository $gnRepository,
        private readonly GnLockService $gnLockService,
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
        $io->title('Verrouillage du GN');

        $gn = $this->resoudreGn($input, $io, $this->gnRepository, static fn (GnRepository $repository): ?Gn => $repository->findNext());
        if (!$gn instanceof Gn) {
            return Command::FAILURE;
        }

        $this->gnLockService->verrouiller($gn);
        $io->success(\sprintf('GN %s verrouillé : groupes verrouillés, choix par défaut et gains de compétence appliqués.', $gn->getLabel()));

        return Command::SUCCESS;
    }
}
