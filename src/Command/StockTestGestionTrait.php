<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Outils communs aux commandes de vérification du module « Gestion du stock » (écrans et services).
 * Tout ce qui est créé pendant un test est annulé à la fin (rollback) : la base reste intacte.
 */
trait StockTestGestionTrait
{
    private int $nbOk = 0;
    private int $nbErreurs = 0;

    private function demarrer(EntityManagerInterface $em): void
    {
        $connexion = $em->getConnection();
        if (method_exists($connexion, 'setNestTransactionsWithSavepoints')) {
            $connexion->setNestTransactionsWithSavepoints(true);
        }

        $connexion->beginTransaction();
    }

    private function terminer(EntityManagerInterface $em, SymfonyStyle $io): int
    {
        $connexion = $em->getConnection();
        while ($connexion->isTransactionActive()) {
            try {
                $connexion->rollBack();
            } catch (\Throwable) {
                break;
            }
        }

        $em->clear();
        $io->newLine();
        $io->writeln(sprintf('Résultat : %d contrôle(s) réussi(s), %d en erreur. Aucune donnée n’a été conservée (test annulé).', $this->nbOk, $this->nbErreurs));

        return 0 === $this->nbErreurs ? 0 : 1;
    }

    private function verifier(SymfonyStyle $io, bool $condition, string $libelle, string $detail = ''): void
    {
        if ($condition) {
            ++$this->nbOk;
            $io->writeln('  [OK] '.$libelle);

            return;
        }

        ++$this->nbErreurs;
        $io->writeln('  [ERREUR] '.$libelle.('' !== $detail ? ' — '.$detail : ''));
    }

    /**
     * Vérifie qu'une action est REFUSÉE avec un message contenant $fragment.
     */
    private function refuser(SymfonyStyle $io, callable $action, string $fragment, string $libelle): void
    {
        try {
            $action();
        } catch (\InvalidArgumentException|\LogicException $e) {
            $this->verifier($io, '' === $fragment || false !== mb_stripos($e->getMessage(), $fragment), $libelle, 'refus avec un autre message : '.$e->getMessage());

            return;
        } catch (\Throwable $e) {
            $this->verifier($io, false, $libelle, 'exception inattendue : '.$e::class.' '.$e->getMessage());

            return;
        }

        $this->verifier($io, false, $libelle, 'l’action aurait dû être refusée');
    }

    /**
     * Vérifie qu'une action RÉUSSIT et renvoie son résultat.
     */
    private function reussir(SymfonyStyle $io, callable $action, string $libelle): mixed
    {
        try {
            $resultat = $action();
            $this->verifier($io, true, $libelle);

            return $resultat;
        } catch (\Throwable $e) {
            $this->verifier($io, false, $libelle, $e::class.' : '.$e->getMessage());

            return null;
        }
    }

    private function scalaire(EntityManagerInterface $em, string $sql, array $parametres = []): mixed
    {
        return $em->getConnection()->fetchOne($sql, $parametres);
    }
}
