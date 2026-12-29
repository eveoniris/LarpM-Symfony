<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Gn;
use App\Entity\GroupeGn;
use App\Entity\NavireOpus;
use App\Repository\FleuveRepository;
use App\Repository\GnRepository;
use App\Repository\NavireOpusRepository;
use App\Repository\TerritoireRepository;
use App\Repository\ZoneMaritimeRepository;
use App\Service\NavireLocalisationTexte;
use App\Service\NavireService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Enregistre un par un les navires déclarés dans groupe_gn (bateaux, bateaux_localisation) et propose une position quand le
 * lieu est reconnu. Les autres restent à placer sur la Magna Carta. Relancer n'ajoute que les navires manquants.
 */
#[AsCommand(name: 'app:navires:reprise', description: 'Enregistre les navires déclarés par les groupes pour un opus (simulation par défaut)')]
class NaviresReprise extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GnRepository $gnRepository,
        private readonly NavireOpusRepository $navireOpusRepository,
        private readonly ZoneMaritimeRepository $zoneMaritimeRepository,
        private readonly FleuveRepository $fleuveRepository,
        private readonly TerritoireRepository $territoireRepository,
        private readonly NavireService $navireService,
        private readonly NavireLocalisationTexte $localisation,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('gn', null, InputOption::VALUE_REQUIRED, 'Id du GN')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Écrit réellement les navires (sinon simulation)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $gn = $this->gnRepository->find((int) $input->getOption('gn'));
        if (!$gn instanceof Gn) {
            $io->error('GN introuvable : indiquez son id avec --gn.');

            return Command::FAILURE;
        }

        // La simulation passe par le même code, puis tout est annulé
        $this->entityManager->beginTransaction();
        $lignes = [];
        $places = 0;
        $alertes = [];
        foreach ($gn->getGroupeGns() as $session) {
            if (0 === $session->getBateaux() && '' !== trim((string) $session->getBateauxLocalisation())) {
                $alertes[] = \sprintf('Groupe %d : un emplacement mais aucun bateau déclaré, rien créé.', $session->getGroupe()->getNumero());
            }
            foreach ($this->reprendre($session, $gn) as $opus) {
                $places += $opus->estPlace() ? 1 : 0;
                $lignes[] = [$opus->getNumeroCarte(), $opus->getTexteOrigine() ?? '-', $opus->estPlace() ? $opus->getLieu() : 'à placer'];
            }
        }

        $io->title('Navires, GN ' . $gn->getLabel());
        $io->table(['Numéro', 'Texte', 'Position proposée'], $lignes);
        foreach ($alertes as $alerte) {
            $io->warning($alerte);
        }
        $io->table(['Navires à créer', 'Position proposée', 'À placer'], [[\count($lignes), $places, \count($lignes) - $places]]);

        if (!(bool) $input->getOption('apply')) {
            $this->entityManager->rollback();
            $io->note("Simulation : rien n'a été écrit. Relancer avec --apply.");

            return Command::SUCCESS;
        }

        $this->entityManager->flush();
        $this->entityManager->commit();
        $io->success(\count($lignes) . ' navire(s) enregistré(s).');

        return Command::SUCCESS;
    }

    /** @return list<NavireOpus> navires créés */
    private function reprendre(GroupeGn $session, Gn $gn): array
    {
        $groupe = $session->getGroupe();
        if ($session->getBateaux() < 1) {
            return [];
        }

        $connus = \count($this->navireOpusRepository->findPourOpus($gn, $groupe));
        $textes = $this->localisation->repartir((string) $session->getBateauxLocalisation(), $session->getBateaux());
        $crees = [];
        foreach (\array_slice($textes, $connus) as $texte) {
            // Sans indication, le navire est au port de son groupe
            $opus = $this->navireService->creer($groupe, $gn);
            if (null !== $texte || '' !== trim((string) $session->getBateauxLocalisation())) {
                $this->situer($opus, $texte);
            }
            $opus->setConfirme(false);
            $crees[] = $opus;
        }

        return $crees;
    }

    private function situer(NavireOpus $opus, ?string $texte): void
    {
        $opus->retirerPosition()->setTexteOrigine($texte);
        if (null === $texte) {
            return;
        }

        $zone = $this->localisation->trouverZone($texte, $this->zoneMaritimeRepository->findAll());
        if (null !== $zone) {
            $opus->placerEnMer($zone);

            return;
        }

        $fleuve = $this->localisation->trouverFleuve($texte, $this->fleuveRepository->findAll());
        $fief = $this->localisation->trouverTerritoire($texte, array_values($this->territoireRepository->findFiefs()));
        if (null !== $fleuve || null !== $fief && $this->localisation->parleDeFleuve($texte)) {
            $opus->placerSurFleuve($fleuve, $fief);
        } elseif (null !== $fief && $this->navireService->aUnPort($fief)) {
            $opus->placerAuPort($fief);
        }
    }
}
