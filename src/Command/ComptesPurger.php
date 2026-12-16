<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Rgpd\CompteInactif;
use App\Service\Rgpd\ComptesInactifsService;
use DateTimeImmutable;
use Exception;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Purge des comptes inactifs (RGPD) : alerte par mail puis anonymisation, voir ComptesInactifsService.
 *
 * Simulation par défaut (aucune écriture, aucun mail), --apply pour exécuter. Le lot borne le total des
 * alertes et anonymisations d'un passage (OVH mutualisé). N'affiche que des compteurs et des ids :
 *   php bin/console app:comptes:purger
 *   php bin/console app:comptes:purger --apply --lot=60
 */
#[AsCommand(name: 'app:comptes:purger', description: 'Alerte puis anonymise les comptes inactifs (simulation par défaut)')]
final class ComptesPurger extends Command
{
    private const int LOT_PAR_DEFAUT = 60;

    public function __construct(
        private readonly ComptesInactifsService $service,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Envoyer les alertes et anonymiser (simulation par défaut)')
            ->addOption('lot', null, InputOption::VALUE_REQUIRED, 'Nombre maximal d\'alertes et d\'anonymisations par passage', (string) self::LOT_PAR_DEFAUT)
            ->addOption('now', null, InputOption::VALUE_REQUIRED, 'Date de référence (tests), ex. 2027-01-01');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $lot = filter_var($input->getOption('lot'), \FILTER_VALIDATE_INT);
        if (false === $lot || $lot < 1) {
            $io->error('Le lot doit être un entier supérieur ou égal à 1.');

            return Command::INVALID;
        }

        try {
            $now = new DateTimeImmutable((string) ($input->getOption('now') ?? 'now'));
        } catch (Exception) {
            $io->error('Date --now invalide.');

            return Command::INVALID;
        }

        // Deux passages simultanés (cron et lancement manuel) alerteraient deux fois.
        $verrou = fopen(sys_get_temp_dir() . '/comptes-purger.lock', 'cb');
        if (false === $verrou || !flock($verrou, \LOCK_EX | \LOCK_NB)) {
            $io->warning('Une purge est déjà en cours.');

            return Command::FAILURE;
        }

        try {
            $apply = (bool) $input->getOption('apply');
            $bilan = $this->service->purger($now, $apply, $lot);
        } finally {
            flock($verrou, \LOCK_UN);
            fclose($verrou);
        }

        $analyse = $bilan['analyse'];
        $io->definitionList(
            ['Mode' => $apply ? 'EXÉCUTION' : 'SIMULATION (ajouter --apply pour exécuter)'],
            ['Date de référence' => $now->format('d/m/Y H:i')],
            ['Lot' => (string) $lot],
            ['À anonymiser (total)' => (string) \count($analyse[ComptesInactifsService::ANONYMISER])],
            [($apply ? 'Anonymisés' : 'Seraient anonymisés') . ' ce passage' => self::ids($bilan['anonymises'])],
            ['À alerter (total)' => (string) \count($analyse[ComptesInactifsService::ALERTER])],
            [($apply ? 'Alertés' : 'Seraient alertés') . ' ce passage' => self::ids($bilan['alertes'])],
            ['Alertés, échéance non atteinte' => (string) \count($analyse[ComptesInactifsService::ATTENDRE])],
            ['Sans adresse valide (jamais alertés ni anonymisés)' => self::ids(self::idsDe($analyse[ComptesInactifsService::SANS_ADRESSE]))],
            ['Exclus : rôle' => (string) \count($analyse[ComptesInactifsService::EXCLU_ROLE])],
            ['Exclus : GN à venir' => (string) \count($analyse[ComptesInactifsService::EXCLU_GN_A_VENIR])],
            ['Exclus : demande de données ouverte' => (string) \count($analyse[ComptesInactifsService::EXCLU_DEMANDE_OUVERTE])],
            [
                'Erreurs' => [] === $bilan['erreurs']
                    ? '0'
                    : implode(', ', array_map(static fn (int $id, string $erreur): string => sprintf('#%d (%s)', $id, $erreur), array_keys($bilan['erreurs']), $bilan['erreurs'])),
            ],
        );

        return [] === $bilan['erreurs'] ? Command::SUCCESS : Command::FAILURE;
    }

    /** @param list<int> $ids */
    private static function ids(array $ids): string
    {
        return [] === $ids ? '0' : sprintf('%d : %s', \count($ids), implode(', ', $ids));
    }

    /**
     * @param list<CompteInactif> $comptes
     *
     * @return list<int>
     */
    private static function idsDe(array $comptes): array
    {
        return array_map(static fn (CompteInactif $compte): int => $compte->id, $comptes);
    }
}
