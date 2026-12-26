<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\StockMouvement;
use App\Service\StockRetourService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:stock:verifier', description: 'Contrôles automatiques du nouveau module stock (retours, doublons, index, sauvegarde)')]
final class StockVerificationCommand extends Command
{
    use StockTestOutilsTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StockRetourService $retourService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('quoi', InputArgument::REQUIRED, 'retour | cloture | exces | doublons | index | sauvegarde');
        $this->addArgument('fichier', InputArgument::OPTIONAL, 'Fichier de sauvegarde (mode sauvegarde)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->initialiserTest($input, $output);
        $quoi = (string) $input->getArgument('quoi');

        try {
            switch ($quoi) {
                case 'retour':
                    $this->testRetour();
                    break;
                case 'cloture':
                    $this->testRefusCloture();
                    break;
                case 'exces':
                    $this->testRefusExces();
                    break;
                case 'doublons':
                    $this->controlerDoublons();
                    break;
                case 'index':
                    $this->controlerIndex();
                    break;
                case 'sauvegarde':
                    $this->sauvegarder((string) $input->getArgument('fichier'));
                    break;
                default:
                    throw new \InvalidArgumentException('Mode inconnu : ' . $quoi);
            }
        } catch (\Throwable $e) {
            $this->io->writeln('  [ERREUR] ' . $e::class . ' : ' . $e->getMessage());

            return Command::FAILURE;
        }

        return 0 === $this->echecs ? Command::SUCCESS : Command::FAILURE;
    }

    private function testRetour(): void
    {
        $this->io->writeln('Test : retour partiel puis regularisation (donnees temporaires)');

        $this->dansTransactionAnnulee(function (): void {
            [$user, $objet] = $this->creerObjetTest(20);
            [$emprunt, $ligne] = $this->creerEmpruntAvecLigneTest($user, $objet, 8);
            $idObjet = $objet->getId();
            $idEmprunt = $emprunt->getId();
            $idLigne = $ligne->getId();

            $this->verifier('Depart : stock physique = 20', 20 === $this->nombreDb($idObjet));
            $this->verifier('Depart : 8 empruntees, 12 disponibles', 8 === $this->restanteDb($idLigne));

            // Retour 1 : 3 en bon etat + 2 abimes reparables (retours physiques).
            $this->retourService->enregistrerRetour(
                $emprunt,
                $user,
                [
                    ['empruntObjet' => $ligne, 'quantite' => 3, 'etatReception' => 'Bon état'],
                    ['empruntObjet' => $ligne, 'quantite' => 2, 'etatReception' => 'Abîmé réparable'],
                ],
                'Test automatique : retour partiel',
            );

            $l = $this->ligneDb($idLigne);
            $this->verifier('Retour partiel : 5 rendues physiquement', 5 === (int) $l['quantite_retournee']);
            $this->verifier('Retour partiel : aucune regularisation', 0 === (int) $l['quantite_regularisee']);
            $this->verifier('Retour partiel : stock physique inchange (20)', 20 === $this->nombreDb($idObjet));
            $this->verifier('Retour partiel : 3 encore empruntees', 3 === $this->restanteDb($idLigne));
            $this->verifier('Retour partiel : dossier reste En cours', 'En cours' === $this->statutDossierDb($idEmprunt));

            // Retour 2 : 2 detruites + 1 perdue (regularisations).
            $this->retourService->enregistrerRetour(
                $emprunt,
                $user,
                [
                    ['empruntObjet' => $ligne, 'quantite' => 2, 'etatReception' => 'Détruit'],
                    ['empruntObjet' => $ligne, 'quantite' => 1, 'etatReception' => 'Perdu'],
                ],
                'Test automatique : regularisation',
            );

            $l = $this->ligneDb($idLigne);
            $this->verifier('Regularisation : 3 regularisees', 3 === (int) $l['quantite_regularisee']);
            $this->verifier('Regularisation : stock physique = 17 (20 - 2 detruites - 1 perdue)', 17 === $this->nombreDb($idObjet));
            $this->verifier('Regularisation : plus rien d\'emprunte', 0 === $this->restanteDb($idLigne));
            $this->verifier('Dossier cloture automatiquement', 'Clôturé' === $this->statutDossierDb($idEmprunt));
            $this->verifier('Aucun mouvement geographique cree', 0 === $this->em->getRepository(StockMouvement::class)->count(['objetOrigine' => $objet]));
        });
    }

    private function testRefusCloture(): void
    {
        $this->io->writeln('Test : retour refuse sur un dossier cloture (donnees temporaires)');

        $this->dansTransactionAnnulee(function (): void {
            [$user, $objet] = $this->creerObjetTest(20);
            [$emprunt, $ligne] = $this->creerEmpruntAvecLigneTest($user, $objet, 8);
            $idEmprunt = $emprunt->getId();
            $idLigne = $ligne->getId();

            $this->retourService->enregistrerRetour($emprunt, $user, [
                ['empruntObjet' => $ligne, 'quantite' => 8, 'etatReception' => 'Bon état'],
            ]);
            $this->verifier('Retour total : dossier cloture', 'Clôturé' === $this->statutDossierDb($idEmprunt));

            $refuse = false;
            try {
                $this->retourService->enregistrerRetour($emprunt, $user, [
                    ['empruntObjet' => $ligne, 'quantite' => 1, 'etatReception' => 'Bon état'],
                ]);
            } catch (\LogicException) {
                $refuse = true;
            }

            $this->verifier('Nouveau retour refuse sur dossier cloture', $refuse);
            $this->verifier('Rien n\'a ete enregistre apres le refus', 8 === (int) $this->ligneDb($idLigne)['quantite_retournee']);
        });
    }

    private function testRefusExces(): void
    {
        $this->io->writeln('Test : retour superieur a la quantite empruntee (donnees temporaires)');

        $this->dansTransactionAnnulee(function (): void {
            [$user, $objet] = $this->creerObjetTest(20);
            [$emprunt, $ligne] = $this->creerEmpruntAvecLigneTest($user, $objet, 8);
            $idLigne = $ligne->getId();

            $refuse = false;
            try {
                $this->retourService->enregistrerRetour($emprunt, $user, [
                    ['empruntObjet' => $ligne, 'quantite' => 9, 'etatReception' => 'Bon état'],
                ]);
            } catch (\InvalidArgumentException) {
                $refuse = true;
            }

            $this->verifier('Retour de 9 sur 8 refuse', $refuse);
            $this->verifier('Rien n\'a ete enregistre apres le refus', 0 === (int) $this->ligneDb($idLigne)['quantite_retournee']);
        });
    }

    private function controlerDoublons(): void
    {
        $this->io->writeln('Controle : doublons existants avant ajout des contraintes d\'unicite');
        $connexion = $this->em->getConnection();

        $controles = [
            'numeros de dossier d\'emprunt' => 'SELECT numero_dossier AS cle, COUNT(*) AS n FROM stock_emprunt GROUP BY numero_dossier HAVING COUNT(*) > 1',
            'objets en double dans un meme dossier' => 'SELECT CONCAT(emprunt_id, \'/\', objet_id) AS cle, COUNT(*) AS n FROM stock_emprunt_objet GROUP BY emprunt_id, objet_id HAVING COUNT(*) > 1',
            'noms de tags' => 'SELECT LOWER(nom) AS cle, COUNT(*) AS n FROM stock_tag GROUP BY LOWER(nom) HAVING COUNT(*) > 1',
        ];

        foreach ($controles as $libelle => $sql) {
            $doublons = $connexion->fetchAllAssociative($sql);
            $this->verifier('Aucun doublon : ' . $libelle, [] === $doublons);
            foreach ($doublons as $d) {
                $this->io->writeln('          doublon : ' . $d['cle'] . ' (' . $d['n'] . ' fois)');
            }
        }
    }

    private function controlerIndex(): void
    {
        $this->io->writeln('Controle : index d\'unicite attendus');
        $connexion = $this->em->getConnection();

        $attendus = [
            'stock_emprunt' => 'UNIQ_STOCK_EMPRUNT_NUMERO_DOSSIER',
            'stock_emprunt_objet' => 'UNIQ_STOCK_EMPRUNT_OBJET_EMPRUNT_OBJET',
            'stock_tag' => 'UNIQ_STOCK_TAG_NOM',
        ];

        foreach ($attendus as $table => $index) {
            $lignes = $connexion->fetchAllAssociative('SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $connexion->quote($index));
            $this->verifier('Index ' . $index . ' present sur ' . $table, [] !== $lignes && 0 === (int) $lignes[0]['Non_unique']);
        }
    }

    private function sauvegarder(string $fichier): void
    {
        if ('' === $fichier) {
            throw new \InvalidArgumentException('Nom de fichier de sauvegarde manquant.');
        }

        $connexion = $this->em->getConnection();
        $tables = array_values(array_filter($connexion->createSchemaManager()->listTableNames(), static fn (string $t): bool => str_starts_with($t, 'stock_')));
        sort($tables);

        $h = fopen($fichier, 'wb');
        if (false === $h) {
            throw new \RuntimeException('Impossible d\'ecrire le fichier ' . $fichier);
        }

        fwrite($h, '-- Sauvegarde des tables stock_* du nouveau module (' . date('Y-m-d H:i:s') . ")\nSET FOREIGN_KEY_CHECKS=0;\n");

        foreach ($tables as $table) {
            $q = '`' . str_replace('`', '``', $table) . '`';
            $creation = $connexion->fetchAssociative('SHOW CREATE TABLE ' . $q);
            $creation = array_values($creation ?: []);
            fwrite($h, "\nDROP TABLE IF EXISTS " . $q . ";\n" . ($creation[1] ?? '') . ";\n");

            $n = 0;
            foreach ($connexion->iterateAssociative('SELECT * FROM ' . $q) as $ligne) {
                $valeurs = array_map(static fn ($v): string => null === $v ? 'NULL' : $connexion->quote((string) $v), $ligne);
                fwrite($h, 'INSERT INTO ' . $q . ' VALUES (' . implode(',', $valeurs) . ");\n");
                ++$n;
            }

            $this->io->writeln('  ' . $table . ' : ' . $n . ' ligne(s) sauvegardee(s)');
        }

        fwrite($h, "\nSET FOREIGN_KEY_CHECKS=1;\n");
        fclose($h);

        $this->verifier('Sauvegarde ecrite (' . count($tables) . ' tables) dans ' . $fichier, is_file($fichier) && filesize($fichier) > 0);
    }
}
