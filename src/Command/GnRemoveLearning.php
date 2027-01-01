<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\LogActionType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

// @mago-expect lint:cyclomatic-complexity
#[AsCommand(name: 'app:gn-remove-learning', description: 'Retire une compétence d\'un personnage et nettoie les entrées XP')]
class GnRemoveLearning extends Command
{
    public function __construct(
        protected readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('personnage_id', InputArgument::REQUIRED, 'ID du personnage')
            ->addArgument('competence_id', InputArgument::REQUIRED, 'ID de la compétence à retirer')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Appliquer les modifications (sinon simulation)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $personnageId = (int) $input->getArgument('personnage_id');
        $competenceId = (int) $input->getArgument('competence_id');
        $dryRun = !$input->getOption('apply');

        $io->title(sprintf('Retrait de la compétence %d du personnage %d', $competenceId, $personnageId));

        $conn = $this->entityManager->getConnection();

        // Look up the competence family label for experience_gain matching
        $sql = 'SELECT cf.label AS famille_label, l.label AS niveau_label
                FROM competence c
                JOIN competence_family cf ON c.competence_family_id = cf.id
                LEFT JOIN level l ON c.level_id = l.id
                WHERE c.id = :cid';
        $stmt = $conn->prepare($sql);
        $stmt->bindValue('cid', $competenceId);
        $result = $stmt->executeQuery();
        $row = $result->fetchAssociative();

        if (!$row) {
            $io->error('Compétence ' . $competenceId . ' introuvable.');

            return Command::FAILURE;
        }

        $familleLabel = (string) $row['famille_label'];
        $niveauLabel = (string) $row['niveau_label'];
        $competenceLabel = trim($familleLabel . ' - ' . $niveauLabel);
        $io->note(sprintf('Compétence ciblée : %s', $competenceLabel));

        // Check personnage exists
        $stmt = $conn->prepare('SELECT id, xp FROM personnage WHERE id = :pid');
        $stmt->bindValue('pid', $personnageId);
        $personnage = $stmt->executeQuery()->fetchAssociative();

        if (!$personnage) {
            $io->error('Personnage ' . $personnageId . ' introuvable.');

            return Command::FAILURE;
        }

        $io->note(sprintf('XP actuel du personnage : %d', $personnage['xp'] ?? 0));

        // Toutes les écritures passent ou aucune
        if (!$dryRun) {
            $conn->beginTransaction();
        }

        try {
            // 1. Delete from personnages_competences
            $stmt = $conn->prepare('SELECT COUNT(*) FROM personnages_competences WHERE personnage_id = :pid AND competence_id = :cid');
            $stmt->bindValue('pid', $personnageId);
            $stmt->bindValue('cid', $competenceId);
            $countPc = (int) $stmt->executeQuery()->fetchOne();

            if ($countPc > 0) {
                $io->note(sprintf('personnages_competences : %d ligne(s) trouvée(s)', $countPc));
                if (!$dryRun) {
                    $stmt = $conn->prepare('DELETE FROM personnages_competences WHERE personnage_id = :pid AND competence_id = :cid');
                    $stmt->bindValue('pid', $personnageId);
                    $stmt->bindValue('cid', $competenceId);
                    $stmt->executeStatement();
                    $io->text('  -> Supprimé');
                }
            } else {
                $io->note('personnages_competences : aucune entrée trouvée');
            }

            // 2. Delete from experience_usage
            $stmt = $conn->prepare('SELECT COUNT(*), COALESCE(SUM(xp_use), 0) FROM experience_usage WHERE personnage_id = :pid AND competence_id = :cid AND deleted_at IS NULL');
            $stmt->bindValue('pid', $personnageId);
            $stmt->bindValue('cid', $competenceId);
            $row = $stmt->executeQuery()->fetchNumeric();
            $countUsage = (int) $row[0];
            $sumUsage = (int) $row[1];

            if ($countUsage > 0) {
                $io->note(sprintf('experience_usage : %d ligne(s) trouvée(s), total xp_use = %d', $countUsage, $sumUsage));
                if (!$dryRun) {
                    $stmt = $conn->prepare('DELETE FROM experience_usage WHERE personnage_id = :pid AND competence_id = :cid');
                    $stmt->bindValue('pid', $personnageId);
                    $stmt->bindValue('cid', $competenceId);
                    $stmt->executeStatement();
                    $io->text('  -> Supprimé');
                }
            } else {
                $io->note('experience_usage : aucune entrée trouvée');
            }

            // 3. Remboursement d'un retrait par l'interface : libellé exact de CompetenceService (« Famille - Niveau »), pour ne
            // pas toucher aux remboursements des autres niveaux de la famille
            $libelle = 'Suppression de la compétence ' . $familleLabel . ' - ' . $niveauLabel;
            // Un gain déjà retiré (deleted_at) n'est plus compté dans l'XP du personnage : on le supprime sans le déduire
            $stmt = $conn->prepare(
                'SELECT COUNT(*), COALESCE(SUM(CASE WHEN deleted_at IS NULL THEN xp_gain ELSE 0 END), 0) FROM experience_gain WHERE personnage_id = :pid AND explanation = :libelle',
            );
            $stmt->bindValue('pid', $personnageId);
            $stmt->bindValue('libelle', $libelle);
            $row = $stmt->executeQuery()->fetchNumeric();
            $countGain = (int) $row[0];
            $sumGain = (int) $row[1];

            if ($countGain > 0) {
                $io->note(sprintf('experience_gain : %d ligne(s) trouvée(s), total xp_gain = %d', $countGain, $sumGain));
                if (!$dryRun) {
                    $stmt = $conn->prepare('DELETE FROM experience_gain WHERE personnage_id = :pid AND explanation = :libelle');
                    $stmt->bindValue('pid', $personnageId);
                    $stmt->bindValue('libelle', $libelle);
                    $stmt->executeStatement();
                    $io->text('  -> Supprimé');
                }
            } else {
                $io->note(sprintf('experience_gain : aucun remboursement « %s » trouvé', $libelle));
            }

            // 4. Soft-delete from personnage_apprentissage
            $stmt = $conn->prepare('SELECT COUNT(*) FROM personnage_apprentissage WHERE personnage_id = :pid AND competence_id = :cid AND deleted_at IS NULL');
            $stmt->bindValue('pid', $personnageId);
            $stmt->bindValue('cid', $competenceId);
            $countApp = (int) $stmt->executeQuery()->fetchOne();

            if ($countApp > 0) {
                $io->note(sprintf('personnage_apprentissage : %d ligne(s) trouvée(s)', $countApp));
                if (!$dryRun) {
                    $stmt = $conn->prepare('UPDATE personnage_apprentissage SET deleted_at = NOW() WHERE personnage_id = :pid AND competence_id = :cid AND deleted_at IS NULL');
                    $stmt->bindValue('pid', $personnageId);
                    $stmt->bindValue('cid', $competenceId);
                    $stmt->executeStatement();
                    $io->text('  -> Soft-deleté');
                }
            } else {
                $io->note('personnage_apprentissage : aucune entrée active trouvée');
            }

            // 5. XP : l'usage supprimé est rendu, le remboursement supprimé est repris. Ajustement de l'XP actuel plutôt
            // qu'un recalcul complet, qui perdait les remboursements d'autres compétences et réintégrait les gains retirés.
            $newXp = (int) ($personnage['xp'] ?? 0) + $sumUsage - $sumGain;
            if (!$dryRun) {
                $stmt = $conn->prepare('UPDATE personnage SET xp = xp + :delta WHERE id = :pid');
                $stmt->bindValue('delta', $sumUsage - $sumGain);
                $stmt->bindValue('pid', $personnageId);
                $stmt->executeStatement();

                // Suppressions en SQL brut : invisibles pour DeletionLogListener, on les trace ici (pas d'utilisateur en CLI)
                $conn->insert('log_action', [
                    'user_id' => null,
                    'date' => date('Y-m-d H:i:s'),
                    'type' => LogActionType::ENTITY_DELETE->value,
                    'data' => json_encode(
                        [
                            'source' => 'command:' . $this->getName(),
                            'personnage_id' => $personnageId,
                            'competence_id' => $competenceId,
                            'deleted' => [
                                'personnages_competences' => $countPc,
                                'experience_usage' => $countUsage,
                                'experience_gain' => $countGain,
                                'personnage_apprentissage_soft' => $countApp,
                            ],
                            'nouveau_xp' => $newXp,
                        ],
                        \JSON_THROW_ON_ERROR,
                    ),
                ]);
                $conn->commit();

                $io->success(sprintf('Terminé. Nouveau XP du personnage %d : %d', $personnageId, $newXp));
            } else {
                $io->note(sprintf('(simulation) Nouveau XP simulé : %d', $newXp));
                $io->success('Simulation terminée, aucune modification. Relancer avec --apply pour appliquer.');
            }
        } catch (\Throwable $e) {
            if ($conn->isTransactionActive()) {
                $conn->rollBack();
            }

            throw $e;
        }

        return Command::SUCCESS;
    }
}
