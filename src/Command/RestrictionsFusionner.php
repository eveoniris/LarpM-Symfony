<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\RestrictionsReprise;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Reprise des restrictions alimentaires vers la liste fermée (simulation par défaut).
 *
 * 1. crée ou met à jour les valeurs de la liste retenue (code, catégorie, ordre) ;
 * 2. reporte les choix des utilisateurs des anciennes valeurs vers les nouvelles, sans doublon ;
 *    « Aucune » est retirée quand l'utilisateur a d'autres valeurs ;
 * 3. supprime les anciennes valeurs ;
 * 4. demande à tout le monde de reconfirmer (date de confirmation remise à vide).
 */
#[AsCommand(name: 'app:restrictions:fusionner', description: 'Reprend les restrictions alimentaires vers la liste fermée (simulation par défaut)')]
class RestrictionsFusionner extends Command
{
    public function __construct(
        private readonly RestrictionsReprise $reprise,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Applique réellement la reprise (sinon simulation)');
        $this->addOption('auteur', null, InputOption::VALUE_REQUIRED, 'Id de l\'utilisateur auteur des nouvelles valeurs (défaut : auteur de la plus ancienne valeur)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $analyse = $this->reprise->analyser();

        // Une valeur hors liste doit avoir une correspondance, sinon on ne touche à rien.
        if ([] !== $analyse['inconnues']) {
            $io->table(['Id', 'Libellé'], $analyse['inconnues']);
            $io->error(\count($analyse['inconnues']) . ' valeur(s) sans correspondance : compléter RestrictionsReferentiel::CORRESPONDANCE avant la reprise.');

            return Command::FAILURE;
        }

        // Reprise déjà faite : ne pas effacer les confirmations saisies depuis.
        if ([] === $analyse['anciennes'] && [] === $analyse['manquantes']) {
            $io->success('Rien à reprendre : la liste retenue est déjà en place.');

            return Command::SUCCESS;
        }

        $auteur = $input->getOption('auteur') ?? $this->connection->fetchOne('SELECT auteur_id FROM restriction ORDER BY id LIMIT 1');
        if ([] !== $analyse['manquantes'] && !is_numeric($auteur)) {
            $io->error('Aucun auteur pour les nouvelles valeurs : préciser --auteur=<id>.');

            return Command::FAILURE;
        }

        $nbLiensApres = array_sum(array_map(\count(...), $analyse['apres']));
        $io->definitionList(
            ['Valeurs de la liste à créer' => \count($analyse['manquantes'])],
            ['Valeurs de la liste déjà présentes' => \count($analyse['parCode'])],
            ['Anciennes valeurs supprimées' => \count($analyse['anciennes'])],
            ['Utilisateurs concernés' => \count($analyse['apres'])],
            ['Liaisons avant / après' => $analyse['nbLiensAvant'] . ' / ' . $nbLiensApres],
            ['Utilisateurs sans valeur après reprise' => \count(array_filter($analyse['apres'], static fn (array $codes): bool => [] === $codes))],
            ['Utilisateurs perdant « Aucune » (exclusive)' => $analyse['aucuneRetiree']],
        );

        if (!$input->getOption('apply')) {
            $io->note('Simulation : rien n\'a été modifié. Relancer avec --apply pour appliquer.');

            return Command::SUCCESS;
        }

        $reconfirmations = $this->reprise->appliquer($analyse, (int) $auteur);

        $io->success(\sprintf(
            'Reprise appliquée : %d liaison(s), %d ancienne(s) valeur(s) supprimée(s), %d confirmation(s) remise(s) à vide.',
            $nbLiensApres,
            \count($analyse['anciennes']),
            $reconfirmations,
        ));

        return Command::SUCCESS;
    }
}
