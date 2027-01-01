<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\StockObjetRepository;
use App\Service\StockEmpruntService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:stock:verifier-emprunt', description: 'Contrôles automatiques de la création des dossiers d\'emprunt (données temporaires)')]
final class StockVerificationEmpruntCommand extends Command
{
    use StockTestOutilsTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StockEmpruntService $empruntService,
        private readonly StockObjetRepository $objetRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('quoi', InputArgument::REQUIRED, 'emprunt | refus');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->initialiserTest($input, $output);

        try {
            switch ((string) $input->getArgument('quoi')) {
                case 'emprunt':
                    $this->testEmprunt();
                    break;
                case 'refus':
                    $this->testRefus();
                    break;
                default:
                    throw new \InvalidArgumentException('Mode inconnu (emprunt | refus).');
            }
        } catch (\Throwable $e) {
            $this->io->writeln('  [ERREUR] ' . $e::class . ' : ' . $e->getMessage());

            return Command::FAILURE;
        }

        return 0 === $this->echecs ? Command::SUCCESS : Command::FAILURE;
    }

    private function testEmprunt(): void
    {
        $this->io->writeln('Test : creation de dossiers d\'emprunt (donnees temporaires)');

        $this->dansTransactionAnnulee(function (): void {
            [$user, $objet] = $this->creerObjetTest(20);
            $idObjet = $objet->getId();
            $connexion = $this->em->getConnection();

            // Dossier A : deux lignes sur le meme objet (5 + 3) -> une seule ligne de 8.
            $a = $this->nouvelEmpruntTest($user);
            $this->empruntService->creerEmprunt($a, $user, [
                ['objet' => $objet, 'quantite' => 5],
                ['objet' => $objet, 'quantite' => 3],
            ]);

            $lignes = $connexion->fetchFirstColumn('SELECT quantite_empruntee FROM stock_emprunt_objet WHERE objet_id = ?', [$idObjet]);
            $this->verifier('Dossier A : une seule ligne de 8 (lignes fusionnees)', [8] === array_map('intval', $lignes));
            $this->verifier('Dossier A : stock physique inchange (20)', 20 === $this->nombreDb($idObjet));
            $this->verifier('Dossier A : statut En cours', 'En cours' === $this->statutDossierDb($a->getId()));
            $this->verifier(
                'Dossier A : responsable du pret enregistre',
                (int) $connexion->fetchOne('SELECT responsable_pret_sortie_id FROM stock_emprunt WHERE id = ?', [$a->getId()]) === $user->getId(),
            );
            $this->verifier('Quantite disponible = 12', 12 === $this->objetRepository->getQuantiteDisponiblePourEmprunt($objet));

            // Dossier B : les 12 restantes.
            $b = $this->nouvelEmpruntTest($user);
            $this->empruntService->creerEmprunt($b, $user, [['objet' => $objet, 'quantite' => 12]]);
            $this->verifier('Dossier B : 12 empruntees, plus rien de disponible', 0 === $this->objetRepository->getQuantiteDisponiblePourEmprunt($objet));
            $this->verifier('Deux dossiers sur le meme objet', 2 === (int) $connexion->fetchOne('SELECT COUNT(*) FROM stock_emprunt_objet WHERE objet_id = ?', [$idObjet]));
            $this->verifier('Stock physique toujours 20', 20 === $this->nombreDb($idObjet));
        });
    }

    private function testRefus(): void
    {
        $this->io->writeln('Test : refus d\'un emprunt trop grand (donnees temporaires)');

        $this->dansTransactionAnnulee(function (): void {
            [$user, $objet] = $this->creerObjetTest(20);
            $idObjet = $objet->getId();
            $connexion = $this->em->getConnection();

            $a = $this->nouvelEmpruntTest($user);
            $this->empruntService->creerEmprunt($a, $user, [['objet' => $objet, 'quantite' => 8]]);

            $b = $this->nouvelEmpruntTest($user);
            $numeroB = $b->getNumeroDossier();
            $refuse = false;
            try {
                $this->empruntService->creerEmprunt($b, $user, [['objet' => $objet, 'quantite' => 13]]);
            } catch (\InvalidArgumentException) {
                $refuse = true;
            }

            $this->verifier('Emprunt de 13 refuse (12 disponibles)', $refuse);
            $this->verifier('Aucun dossier B enregistre', 0 === (int) $connexion->fetchOne('SELECT COUNT(*) FROM stock_emprunt WHERE numero_dossier = ?', [$numeroB]));
            $this->verifier('Une seule ligne d\'emprunt sur l\'objet', 1 === (int) $connexion->fetchOne('SELECT COUNT(*) FROM stock_emprunt_objet WHERE objet_id = ?', [$idObjet]));
        });
    }
}
