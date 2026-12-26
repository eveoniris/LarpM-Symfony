<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\StockEmprunt;
use App\Entity\StockEmpruntObjet;
use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\User;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Outils communs aux commandes de vérification du module stock.
 * Les classes qui l'utilisent doivent avoir une propriété $em (EntityManagerInterface).
 * Les données de test sont créées dans une transaction qui est TOUJOURS annulée :
 * aucune donnée réelle n'est modifiée.
 */
trait StockTestOutilsTrait
{
    private SymfonyStyle $io;
    private int $echecs = 0;

    private function initialiserTest(InputInterface $input, OutputInterface $output): void
    {
        $this->io = new SymfonyStyle($input, $output);
        $this->echecs = 0;
    }

    private function verifier(string $libelle, bool $ok): void
    {
        if ($ok) {
            $this->io->writeln('  [OK]    ' . $libelle);

            return;
        }

        ++$this->echecs;
        $this->io->writeln('  [ECHEC] ' . $libelle);
    }

    private function dansTransactionAnnulee(callable $action): void
    {
        $connexion = $this->em->getConnection();
        $connexion->beginTransaction();

        try {
            $action();
        } finally {
            try {
                $connexion->rollBack();
            } catch (\Throwable) {
                // Rien à annuler.
            }
        }
    }

    /**
     * @return array{0: User, 1: StockObjet}
     */
    private function creerObjetTest(int $stock): array
    {
        $user = $this->em->getRepository(User::class)->findOneBy([]);
        if (!$user instanceof User) {
            throw new \RuntimeException('Aucun utilisateur en base : impossible de creer les donnees de test.');
        }

        $s = strtoupper(bin2hex(random_bytes(3)));

        $localisation = new StockLocalisation();
        $localisation
            ->setNom('Localisation de test')
            ->setCode('ZZT' . $s)
            ->setActif(true);

        $rangement = new StockRangement();
        $rangement
            ->setNom('Rangement de test')
            ->setCode('R' . $s)
            ->setLocalisation($localisation)
            ->setActif(true);

        $objet = new StockObjet();
        $objet
            ->setNumero('TEST-' . $s)
            ->setNom('Chaises de test')
            ->setNature('HRP')
            ->setLocalisation($localisation)
            ->setRangement($rangement)
            ->setStatut('En stock')
            ->setEtat('Bon état')
            ->setProprietaire('Test')
            ->setNombre($stock)
            ->setUnite('U')
            ->setEmpruntable(true);

        $this->em->persist($localisation);
        $this->em->persist($rangement);
        $this->em->persist($objet);
        $this->em->flush();

        return [$user, $objet];
    }

    private function nouvelEmpruntTest(User $user): StockEmprunt
    {
        $emprunt = new StockEmprunt();
        $emprunt
            ->setNumeroDossier('TEST-' . strtoupper(bin2hex(random_bytes(4))))
            ->setNomEmprunteur('Emprunteur de test')
            ->setTelephone('0000000000')
            ->setRaisonEmprunt('Test automatique')
            ->setLieuUtilisation('Test')
            ->setDateRetourPrevue(new \DateTimeImmutable('+7 days'))
            ->setResponsablePretSortie($user);

        return $emprunt;
    }

    /**
     * @return array{0: StockEmprunt, 1: StockEmpruntObjet}
     */
    private function creerEmpruntAvecLigneTest(User $user, StockObjet $objet, int $quantite): array
    {
        $emprunt = $this->nouvelEmpruntTest($user);
        $ligne = new StockEmpruntObjet();
        $ligne->setQuantiteEmpruntee($quantite);
        $objet->addStockEmpruntObjet($ligne);
        $emprunt->addStockEmpruntObjet($ligne);

        $this->em->persist($emprunt);
        $this->em->persist($ligne);
        $this->em->flush();

        return [$emprunt, $ligne];
    }

    /**
     * @return array<string, mixed>
     */
    private function ligneDb(?int $id): array
    {
        return $this->em->getConnection()->fetchAssociative('SELECT quantite_empruntee, quantite_retournee, quantite_regularisee FROM stock_emprunt_objet WHERE id = ?', [$id]) ?: [];
    }

    private function nombreDb(?int $objetId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT nombre FROM stock_objet WHERE id = ?', [$objetId]);
    }

    private function statutDossierDb(?int $empruntId): string
    {
        return (string) $this->em->getConnection()->fetchOne('SELECT statut_dossier FROM stock_emprunt WHERE id = ?', [$empruntId]);
    }

    private function restanteDb(?int $ligneId): int
    {
        $l = $this->ligneDb($ligneId);

        return max(0, (int) $l['quantite_empruntee'] - (int) $l['quantite_retournee'] - (int) $l['quantite_regularisee']);
    }
}
