<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Service\InformationFichiers;
use App\Service\MailService;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Envoie un message système important (et son e-mail) à une liste de comptes, par lots.
 *
 * Liste : une ligne par compte, "id;ordre;variante" (ordre croissant = envoyé d'abord ; variante = nom du texte).
 * Textes : fichiers <dossier>/<variante>.md, première ligne = sujet, le reste = message.
 * Un compte qui a déjà reçu un de ces sujets n'est jamais servi deux fois.
 *
 * Simulation par défaut (aucune écriture), --apply pour envoyer :
 *   php bin/console app:information:envoyer --liste=var/information/comptes.csv --textes=var/information --lot=60 --apply
 */
#[AsCommand(name: 'app:information:envoyer', description: 'Envoie un message important et son e-mail à une liste de comptes, par lots')]
final class InformationEnvoyer extends Command
{
    private const int LOT_PAR_DEFAUT = 60;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MailService $mailService,
        private readonly InformationFichiers $fichiers,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('liste', null, InputOption::VALUE_REQUIRED, 'Fichier "id;ordre;variante"')
            ->addOption('textes', null, InputOption::VALUE_REQUIRED, 'Dossier des textes <variante>.md')
            ->addOption('lot', null, InputOption::VALUE_REQUIRED, 'Nombre de comptes servis par passage', (string) self::LOT_PAR_DEFAUT)
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Envoyer (simulation par défaut)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $lot = (int) $input->getOption('lot');
        if ($lot < 1) {
            $io->error('Le lot doit être supérieur ou égal à 1.');

            return Command::INVALID;
        }

        try {
            $liste = $this->fichiers->lireListe((string) $input->getOption('liste'));
            $textes = $this->fichiers->lireTextes((string) $input->getOption('textes'), $liste);
        } catch (RuntimeException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        // Deux passages simultanés (cron et lancement manuel) enverraient deux fois.
        $verrou = fopen(sys_get_temp_dir() . '/information-envoyer.lock', 'cb');
        if (false === $verrou || !flock($verrou, \LOCK_EX | \LOCK_NB)) {
            $io->warning('Un envoi est déjà en cours.');

            return Command::FAILURE;
        }

        $apply = (bool) $input->getOption('apply');
        $connexions = $this->dernieresConnexions(array_keys($liste));
        $dejaServis = $this->dejaServis(array_column($textes, 'sujet'));
        $restants = array_keys(array_diff_key(array_intersect_key($liste, $connexions), $dejaServis));
        // Ordre demandé d'abord, puis les comptes connectés le plus récemment.
        usort($restants, static fn (int $a, int $b): int => [$liste[$a]['ordre'], $connexions[$b]] <=> [$liste[$b]['ordre'], $connexions[$a]]);

        $servis = 0;
        $sansAdresse = [];
        foreach (\array_slice($restants, 0, $lot) as $id) {
            $user = $this->entityManager->find(User::class, $id);
            if (!$user instanceof User) {
                continue;
            }

            $adresse = $user->getAdresseDeContact();
            if (null === $adresse) {
                $sansAdresse[] = $id;
            }

            if ($apply) {
                $texte = $textes[$liste[$id]['variante']];
                $this->mailService->newImportantMessage($user, $texte['message'], $texte['sujet'], $adresse);
            }

            ++$servis;
        }

        $io->definitionList(
            ['Mode' => $apply ? 'ENVOI' : 'SIMULATION (ajouter --apply pour envoyer)'],
            ['Comptes dans la liste' => (string) \count($liste)],
            ['Introuvables' => (string) (\count($liste) - \count($connexions))],
            ['Déjà servis' => (string) \count(array_intersect_key($dejaServis, $liste))],
            ['Ce passage' => (string) $servis],
            ['Restants ensuite' => (string) (\count($restants) - $servis)],
            ['Sans adresse valide (message interne seul)' => [] === $sansAdresse ? '0' : implode(', ', $sansAdresse)],
        );

        flock($verrou, \LOCK_UN);
        fclose($verrou);

        return Command::SUCCESS;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, int> horodatage de dernière connexion par compte existant (0 si jamais connecté)
     */
    private function dernieresConnexions(array $ids): array
    {
        /** @var list<array{id: int, lastConnectionDate: ?\DateTimeInterface}> $lignes */
        $lignes = $this->entityManager
            ->createQuery('SELECT u.id, u.lastConnectionDate FROM App\Entity\User u WHERE u.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getArrayResult();

        $connexions = [];
        foreach ($lignes as $ligne) {
            $connexions[(int) $ligne['id']] = $ligne['lastConnectionDate']?->getTimestamp() ?? 0;
        }

        return $connexions;
    }

    /**
     * @param list<string> $sujets
     *
     * @return array<int, true>
     */
    private function dejaServis(array $sujets): array
    {
        /** @var list<array{id: int|string}> $lignes */
        $lignes = $this->entityManager
            ->createQuery('SELECT IDENTITY(m.userRelatedByDestinataire) AS id FROM App\Entity\Message m WHERE m.important = true AND m.userRelatedByAuteur IS NULL AND m.title IN (:sujets)')
            ->setParameter('sujets', $sujets)
            ->getArrayResult();

        return array_fill_keys(array_map(intval(...), array_column($lignes, 'id')), true);
    }
}
