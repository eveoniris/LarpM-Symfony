<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\StockEmprunt;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Met à jour automatiquement le statut « En retard » des dossiers d'emprunt :
 * - « En cours » dont la date de retour prévue est dépassée devient « En retard » ;
 * - « En retard » dont la date prévue a été repoussée (ou supprimée) redevient « En cours ».
 * Les dossiers « Litige » et « Clôturé » ne sont jamais modifiés.
 *
 * À planifier une fois par jour (cron) : docker compose exec -T webserver php bin/console app:stock:maj-retards
 */
#[AsCommand(name: 'app:stock:maj-retards', description: 'Met à jour le statut « En retard » des dossiers d\'emprunt du nouveau module stock')]
final class StockMajRetardsCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche ce qui serait modifié, sans rien enregistrer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $simulation = (bool) $input->getOption('dry-run');
        $aujourdhui = new \DateTimeImmutable('today');

        $idsRetard = $this->em
            ->createQuery('SELECT e.id FROM ' . StockEmprunt::class . ' e
             WHERE e.statutDossier = :statut AND e.dateRetourPrevue IS NOT NULL AND e.dateRetourPrevue < :aujourdhui')
            ->setParameter('statut', 'En cours')
            ->setParameter('aujourdhui', $aujourdhui, Types::DATE_IMMUTABLE)
            ->getScalarResult();
        $idsRetard = array_column($idsRetard, 'id');

        $idsRetablir = $this->em
            ->createQuery('SELECT e.id FROM ' . StockEmprunt::class . ' e
             WHERE e.statutDossier = :statut AND (e.dateRetourPrevue IS NULL OR e.dateRetourPrevue >= :aujourdhui)')
            ->setParameter('statut', 'En retard')
            ->setParameter('aujourdhui', $aujourdhui, Types::DATE_IMMUTABLE)
            ->getScalarResult();
        $idsRetablir = array_column($idsRetablir, 'id');

        $io->writeln(sprintf('%d dossier(s) a passer "En retard", %d a repasser "En cours".', count($idsRetard), count($idsRetablir)));

        if ($simulation) {
            $io->writeln('Simulation (--dry-run) : rien n\'a ete modifie.');

            return Command::SUCCESS;
        }

        $modifies = 0;
        $passages = [
            ['En cours',  'En retard', $idsRetard],
            ['En retard', 'En cours',  $idsRetablir],
        ];
        foreach ($passages as [$ancien, $nouveau, $ids]) {
            foreach ($ids as $id) {
                $modifies += $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($id, $ancien, $nouveau, $aujourdhui): int {
                    $emprunt = $em->find(StockEmprunt::class, $id, LockMode::PESSIMISTIC_WRITE);
                    if (!$emprunt instanceof StockEmprunt || $emprunt->getStatutDossier() !== $ancien) {
                        return 0;
                    }

                    $prevue = $emprunt->getDateRetourPrevue();
                    $enRetard = null !== $prevue && $prevue < $aujourdhui;
                    if (('En retard' === $nouveau) !== $enRetard) {
                        return 0;
                    }

                    $emprunt->setStatutDossier($nouveau);

                    return 1;
                });
            }
        }

        $io->writeln(sprintf('%d dossier(s) mis a jour.', $modifies));

        return Command::SUCCESS;
    }
}
