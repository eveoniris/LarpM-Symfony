<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\CarteSymbole;
use App\Enum\CarteSymboleType;
use App\Repository\CarteSymboleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Pose sur la Magna Carta les villes et capitales de l'ancien outil de carte. Un lieu déjà présent, par son nom ou sa
 * position, n'est pas repris : la commande peut être relancée.
 */
#[AsCommand(name: 'app:carte:villes', description: "Reprend les villes et capitales de l'ancienne carte (simulation par défaut)")]
class CarteVillesReprise extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CarteSymboleRepository $carteSymboleRepository,
        #[Autowire('%kernel.project_dir%/config/carte_villes.json')]
        private readonly string $fichier,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Écrit réellement les villes (sinon simulation)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var list<array{type: string, nom: string|null, point: array{float, float}}> $lieux */
        $lieux = json_decode((string) file_get_contents($this->fichier), associative: true, flags: \JSON_THROW_ON_ERROR);

        $presents = [];
        foreach ($this->carteSymboleRepository->findBy(['type' => [CarteSymboleType::VILLE, CarteSymboleType::CAPITALE]]) as $symbole) {
            $presents[mb_strtolower((string) $symbole->getLibelle())] = true;
            $presents[$symbole->getGeojson()] = true;
        }

        $lignes = [];
        $repris = 0;
        foreach ($lieux as ['type' => $type, 'nom' => $nom, 'point' => $point]) {
            $geojson = json_encode(['type' => 'Feature', 'properties' => new \stdClass(), 'geometry' => ['type' => 'Point', 'coordinates' => $point]], \JSON_THROW_ON_ERROR);
            $symboleType = CarteSymboleType::from($type);
            $present = isset($presents[$geojson]) || null !== $nom && isset($presents[mb_strtolower($nom)]);
            $lignes[] = [$symboleType->getLabel(), $nom ?? '(sans nom)', implode(', ', $point), $present ? 'déjà présente' : 'reprise'];
            if (!$present) {
                $this->entityManager->persist((new CarteSymbole($symboleType, $geojson))->setLibelle($nom));
                ++$repris;
            }
        }

        $io->title('Villes et capitales');
        $io->table(['Type', 'Nom', 'Position', 'Résultat'], $lignes);

        if (!(bool) $input->getOption('apply')) {
            $io->note(\sprintf("Simulation : %d lieu(x) à reprendre, rien n'a été écrit. Relancer avec --apply.", $repris));

            return Command::SUCCESS;
        }

        $this->entityManager->flush();
        $io->success($repris . ' lieu(x) repris.');

        return Command::SUCCESS;
    }
}
