<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\PersonnageVerrouillageGnService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:gn-lock-set-default-character', description: 'Donne Les personnages par défault')]
class GnLockSetDefaultCharacter extends Command
{
    public function __construct(
        protected readonly PersonnageVerrouillageGnService $verrouillageGnService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Attribution des personnages par défaut');

        $this->verrouillageGnService->lockGnSetDefaultCharacter();
        $this->verrouillageGnService->lockGnSetDefaultSecondCharacter();

        return Command::SUCCESS;
    }
}
