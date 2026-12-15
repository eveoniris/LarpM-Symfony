<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Rgpd\ResultatTraitement;
use App\Service\Rgpd\TraitementDemandesService;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Exécute les demandes d'effacement et de désactivation confirmées (RGPD).
 *
 * Simulation par défaut (aucune écriture, aucun mail), --apply pour appliquer. À lancer chaque jour en cron :
 *   php bin/console app:donnees:traiter --apply
 * --now (Y-m-d H:i:s) fixe la date de référence, pour les tests et les démonstrations.
 */
#[AsCommand(name: 'app:donnees:traiter', description: 'Exécute les demandes de données personnelles confirmées (effacement, désactivation)')]
final class TraiterDemandesDonnees extends Command
{
    public function __construct(
        private readonly TraitementDemandesService $traitement,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Appliquer le traitement (simulation par défaut)')
            ->addOption('now', null, InputOption::VALUE_REQUIRED, 'Date de référence au format Y-m-d H:i:s (tests, démonstrations)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');

        $now = new DateTimeImmutable();
        $option = $input->getOption('now');
        if (is_string($option) && '' !== $option) {
            $parse = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $option);
            if (false === $parse) {
                $io->error('Format de --now invalide, attendu Y-m-d H:i:s.');

                return Command::INVALID;
            }
            $now = $parse;
        }

        $resultats = $this->traitement->traiter($now, $apply);
        $rappel = $this->traitement->rappeler($now, $apply);

        if ([] === $resultats) {
            $io->writeln('Aucune demande à traiter.');
        } else {
            $io->table(['Demande', 'Type', 'Statut actuel', 'Action prévue'], array_map(static fn (ResultatTraitement $r): array => [
                $r->reference,
                $r->type,
                $r->statutAvant,
                $r->libelle . (null !== $r->erreur ? ' (ERREUR : ' . $r->erreur . ')' : ''),
            ], $resultats));
        }

        $io->writeln(sprintf($apply ? 'Rappels de nettoyage envoyés aux scénaristes : %d.' : 'Rappels de nettoyage à envoyer aux scénaristes : %d.', $rappel['rappels']));

        $erreurs = array_filter($resultats, static fn (ResultatTraitement $r): bool => null !== $r->erreur);
        if ([] !== $erreurs || [] !== $rappel['erreurs']) {
            $io->error(sprintf('%d demande(s) ou rappel(s) en erreur, voir les logs.', count($erreurs) + count($rappel['erreurs'])));

            return Command::FAILURE;
        }

        if ([] === $resultats) {
            return Command::SUCCESS;
        }

        if ($apply) {
            $io->success(sprintf('%d demande(s) examinée(s).', count($resultats)));
        } else {
            $io->note('Simulation : rien n\'a été écrit ni envoyé. Relancez avec --apply.');
        }

        return Command::SUCCESS;
    }
}
