<?php

declare(strict_types=1);

namespace App\Command;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Rétention des restrictions alimentaires (données de santé, RGPD art. 9).
 *
 * Efface les restrictions d'un utilisateur six mois après la plus récente de ces deux dates :
 * la fin de son dernier GN (inscription comprise, donc jamais avant un GN à venir) ou sa dernière saisie.
 * Un GN sans date compte comme à venir. La date de confirmation est remise à vide : l'utilisateur ressaisira.
 *
 * Simulation par défaut, --apply pour appliquer. À lancer chaque jour en cron :
 *   php bin/console app:restrictions:purger --apply
 */
#[AsCommand(name: 'app:restrictions:purger', description: 'Efface les restrictions alimentaires six mois après le dernier GN ou la dernière saisie')]
final class RestrictionsPurger extends Command
{
    private const int DEFAULT_MOIS = 6;

    public function __construct(
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Appliquer les changements (simulation par défaut)')
            ->addOption('mois', null, InputOption::VALUE_REQUIRED, 'Délai en mois après le dernier GN ou la dernière saisie', (string) self::DEFAULT_MOIS);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $mois = (int) $input->getOption('mois');
        if ($mois < 6) {
            $io->error('Le délai ne peut pas être inférieur à 6 mois (règle validée par l\'association).');

            return Command::INVALID;
        }

        $limite = (new DateTimeImmutable())->modify(\sprintf('-%d months', $mois));
        $userIds = array_map(\intval(...), $this->connection->fetchFirstColumn(
            "SELECT u.id
             FROM user u
             LEFT JOIN (
                 SELECT p.user_id, MAX(COALESCE(g.date_fin, g.date_debut, '9999-12-31')) AS dernier_gn
                 FROM participant p
                 JOIN gn g ON g.id = p.gn_id
                 GROUP BY p.user_id
             ) d ON d.user_id = u.id
             WHERE (u.restrictions_saisies_le IS NOT NULL OR EXISTS (SELECT 1 FROM user_has_restriction uhr WHERE uhr.user_id = u.id))
               AND GREATEST(COALESCE(d.dernier_gn, '1000-01-01'), COALESCE(u.restrictions_saisies_le, '1000-01-01')) < :limite",
            ['limite' => $limite->format('Y-m-d H:i:s')],
        ));

        $io->definitionList(['Mode' => $input->getOption('apply') ? 'APPLIQUÉ' : 'SIMULATION (ajouter --apply pour appliquer)'], ['Règle' => \sprintf(
            'dernier GN et dernière saisie antérieurs au %s (%d mois)',
            $limite->format('d/m/Y'),
            $mois,
        )]);

        if (!$input->getOption('apply')) {
            $io->note(\sprintf('%d utilisateur(s) seraient purgés.', \count($userIds)));

            return Command::SUCCESS;
        }

        $liens = $this->connection->transactional(function () use ($userIds): int {
            $parametres = ['ids' => [0, ...$userIds]];
            $types = ['ids' => ArrayParameterType::INTEGER];
            $liens = (int) $this->connection->executeStatement('DELETE FROM user_has_restriction WHERE user_id IN (:ids)', $parametres, $types);
            $this->connection->executeStatement('UPDATE user SET restrictions_saisies_le = NULL WHERE id IN (:ids)', $parametres, $types);

            return $liens;
        });

        $io->success(\sprintf('%d utilisateur(s) purgé(s), %d restriction(s) effacée(s).', \count($userIds), $liens));

        return Command::SUCCESS;
    }
}
