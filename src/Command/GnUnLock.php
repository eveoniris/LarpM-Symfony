<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Gn;
use App\Repository\GnRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:gn-unlock', description: 'Déverrouille tous les groupes du GN et le passe en inactif')]
class GnUnLock extends Command
{
    use GnArgumentTrait;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GnRepository $gnRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('gn', InputArgument::OPTIONAL, 'Id du GN (par défaut : le GN actif)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Déverrouillage des modifications des groupes et joueurs du GN');

        $gn = $this->resoudreGn($input, $io, $this->gnRepository, static fn (GnRepository $repository): ?Gn => $repository->findCurrentActive());
        if (!$gn instanceof Gn) {
            return Command::FAILURE;
        }

        $this->gnRepository->unlockAllGroup($gn);
        $gn->setActif(false);
        $this->entityManager->flush();
        $io->success(\sprintf('GN %s déverrouillé et inactif.', $gn->getLabel()));

        return Command::SUCCESS;
    }
}
