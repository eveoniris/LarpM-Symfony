<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\TerritoireRepository;
use App\Service\CarteGeometrieService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reprend les positions d'icônes placées à la main dans l'ancien outil de carte, pour les fiefs que le placement
 * automatique met nettement ailleurs. Un fief déjà placé à la main, ou un point hors du tracé actuel, est laissé tel quel.
 */
#[AsCommand(name: 'app:carte:positions', description: "Reprend les positions d'icônes de l'ancienne carte (simulation par défaut)")]
class CartePositionsReprise extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TerritoireRepository $territoireRepository,
        private readonly CarteGeometrieService $carteGeometrieService,
        #[Autowire('%kernel.project_dir%/config/carte_positions.json')]
        private readonly string $fichier,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Écrit réellement les positions (sinon simulation)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var array<int, array{float, float}> $positions */
        $positions = json_decode((string) file_get_contents($this->fichier), associative: true, flags: \JSON_THROW_ON_ERROR);

        $lignes = [];
        $repris = 0;
        foreach ($positions as $id => $position) {
            $fief = $this->territoireRepository->find($id);
            $geojson = (string) $fief?->getGeojson();
            $point = json_encode(['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => $position]], \JSON_THROW_ON_ERROR);
            $refus = match (true) {
                null === $fief => 'fief introuvable',
                null !== $fief->getCartePosition() => 'déjà placé à la main',
                !$this->carteGeometrieService->estValide($geojson, ['Polygon', 'MultiPolygon']) => 'sans tracé',
                $this->carteGeometrieService->distance($point, $geojson) > 0 => 'hors du tracé actuel',
                default => null,
            };
            $lignes[] = [$id, $fief?->getNom() ?? '-', $refus ?? 'repris'];
            if (null === $refus) {
                $fief?->setCartePosition($position);
                ++$repris;
            }
        }

        $io->title('Positions des icônes de fief');
        $io->table(['Id', 'Fief', 'Résultat'], $lignes);

        if (!(bool) $input->getOption('apply')) {
            $io->note(\sprintf("Simulation : %d position(s) à reprendre, rien n'a été écrit. Relancer avec --apply.", $repris));

            return Command::SUCCESS;
        }

        $this->entityManager->flush();
        $io->success($repris . ' position(s) reprise(s).');

        return Command::SUCCESS;
    }
}
