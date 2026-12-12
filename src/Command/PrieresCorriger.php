<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\AttributeType;
use App\Entity\Personnage;
use App\Entity\Priere;
use App\Repository\PersonnageRepository;
use App\Service\PretriseManquanteService;
use App\Service\PrieresCorrectionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Ramène les prières des personnages vivants au quota de leurs compétences : retire les prières en trop
 * (sphère hors religion Fervent/Fanatique, ou niveau sans compétence Prêtrise) et ajoute les manquantes
 * quand le personnage a une religion principale Fervent/Fanatique. Avec --ajouter-pretrise, un personnage qui a des
 * prières sans la Prêtrise du niveau reçoit plutôt cette Prêtrise (payée en XP) au lieu de perdre ses prières.
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
#[AsCommand(name: 'app:prieres:corriger', description: 'Ramène les prières des personnages au quota de leurs compétences (simulation par défaut)')]
class PrieresCorriger extends Command
{
    private const int LOT = 200;
    private const string MOTIF_PRETRISE_AJOUTEE = 'Prêtrise ajoutée : prière hors religion Fervent/Fanatique';

    private bool $apply = false;
    private bool $avecAjouts = true;
    private bool $avecRetraits = true;
    private bool $avecOrphelines = true;

    /** @var list<list<int|string|null>> */
    private array $rows = [];

    /** @var array<string, int> */
    private array $bilan = ['retirer' => 0, 'ajouter' => 0, 'ambigu' => 0, 'pretrise' => 0, 'gain' => 0, 'anomalie' => 0];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PrieresCorrectionService $correction,
        private readonly PretriseManquanteService $pretriseManquante,
        private readonly PersonnageRepository $personnageRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Applique réellement les retraits et ajouts (sinon simulation)')
            ->addOption('personnage', null, InputOption::VALUE_REQUIRED, 'Limite à un personnage (id)')
            ->addOption('classe', null, InputOption::VALUE_REQUIRED, 'Limite à une classe (id), ex. 21 pour les prêtres')
            ->addOption('sans-orphelines', null, InputOption::VALUE_NONE, 'Ne retire pas les prières des niveaux sans compétence Prêtrise')
            ->addOption('ajouts-seuls', null, InputOption::VALUE_NONE, 'N\'applique que les ajouts (prières manquantes, Prêtrise avec --ajouter-pretrise)')
            ->addOption('retraits-seuls', null, InputOption::VALUE_NONE, 'N\'applique que les retraits')
            ->addOption('sans-ajouts', null, InputOption::VALUE_NONE, 'Ancien nom de --retraits-seuls')
            ->addOption(
                'ajouter-pretrise',
                null,
                InputOption::VALUE_NONE,
                'Prières sans Prêtrise du niveau : achète en XP les niveaux manquants (gain spécial pour un PNJ sans assez d\'XP, anomalie signalée pour un joueur), puis retire les prières hors religion Fervent/Fanatique',
            )
            ->addOption('limite', null, InputOption::VALUE_REQUIRED, 'Nombre de lignes listées (0 = toutes)', '0');
    }

    // @mago-expect lint:halstead
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $retraitsSeuls = (bool) $input->getOption('retraits-seuls') || (bool) $input->getOption('sans-ajouts');
        if ($retraitsSeuls && (bool) $input->getOption('ajouts-seuls')) {
            $io->error('--ajouts-seuls et --retraits-seuls ne vont pas ensemble.');

            return Command::INVALID;
        }
        if ($retraitsSeuls && (bool) $input->getOption('ajouter-pretrise')) {
            $io->error('--ajouter-pretrise est un ajout : il ne va pas avec --retraits-seuls (les prières seraient retirées sans la Prêtrise).');

            return Command::INVALID;
        }

        $this->rows = [];
        $this->bilan = array_map(static fn (): int => 0, $this->bilan);
        $this->apply = (bool) $input->getOption('apply');
        $this->avecAjouts = !$retraitsSeuls;
        $this->avecRetraits = !$input->getOption('ajouts-seuls');
        $this->avecOrphelines = !$input->getOption('sans-orphelines');
        $ajouterPretrise = (bool) $input->getOption('ajouter-pretrise');
        $personnagesTouches = 0;

        foreach (array_chunk($this->ids($input), self::LOT) as $lot) {
            foreach ($this->personnageRepository->findBy(['id' => $lot]) as $personnage) {
                $avant = \count($this->rows);
                if (!$ajouterPretrise || !$this->traiterPretrise($personnage)) {
                    $this->traiterPrieres($personnage);
                }
                $personnagesTouches += \count($this->rows) > $avant ? 1 : 0;
            }

            if ($this->apply) {
                $this->entityManager->flush();
            }
            $this->entityManager->clear();
            $this->pretriseManquante->reinitialiser();
        }

        if ([] === $this->rows) {
            $io->success('Aucune prière à corriger.');

            return Command::SUCCESS;
        }

        $limite = max(0, (int) $input->getOption('limite'));
        $io->table(['Id', 'Personnage', 'Classe', 'Action', 'Niveau', 'Prière', 'Sphère', 'Motif'], 0 === $limite ? $this->rows : \array_slice($this->rows, offset: 0, length: $limite));
        $io->table(['Retraits', 'Ajouts', 'Prêtrises ajoutées', 'Gains PNJ', 'Anomalies XP', 'Cas ambigus (rien fait)', 'Personnages'], [[
            $this->bilan['retirer'],
            $this->bilan['ajouter'],
            $this->bilan['pretrise'],
            $this->bilan['gain'],
            $this->bilan['anomalie'],
            $this->bilan['ambigu'],
            $personnagesTouches,
        ]]);

        if ($this->bilan['anomalie'] > 0) {
            $io->warning($this->bilan['anomalie'] . ' anomalie(s) Prêtrise (XP insuffisante, niveau absent, sans classe) : rien modifié pour ces personnages, à traiter par les orgas.');
        }

        if (!$this->apply) {
            $io->note("Simulation : rien n'a été écrit. Relancer avec --apply pour appliquer.");

            return Command::SUCCESS;
        }

        $io->success($this->bilan['retirer'] . ' prière(s) retirée(s), ' . $this->bilan['ajouter'] . ' ajoutée(s), ' . $this->bilan['pretrise'] . ' Prêtrise(s) ajoutée(s).');

        return Command::SUCCESS;
    }

    /** Correction habituelle : retraits et ajouts qui ramènent les prières au quota des compétences. */
    private function traiterPrieres(Personnage $personnage): void
    {
        foreach ($this->correction->analyser($personnage, $this->avecOrphelines) as $action) {
            $estAjout = 'ajouter' === $action['action'];
            if ($estAjout ? !$this->avecAjouts : !$this->avecRetraits) {
                continue;
            }

            $this->noter($personnage, $action['action'], (string) $action['niveau'], $action['priere'], $action['motif']);
            if ($this->apply) {
                $this->appliquer($personnage, $action);
            }
        }
    }

    /**
     * Prières sans la Prêtrise du niveau : achat des niveaux manquants puis retrait des prières hors religion
     * Fervent/Fanatique (le joueur recevra celles de la religion qu'il choisira). Renvoie false si rien à faire.
     */
    private function traiterPretrise(Personnage $personnage): bool
    {
        $analyse = $this->pretriseManquante->analyser($personnage);
        if ('aucun' === $analyse['statut']) {
            return false;
        }

        $niveaux = implode(', ', $analyse['niveaux']);
        if ('anomalie' === $analyse['statut']) {
            $this->noter($personnage, 'anomalie', $niveaux, null, $analyse['motif']);

            return true;
        }

        if ($analyse['gain'] > 0) {
            $this->noter($personnage, 'gain', $niveaux, null, PretriseManquanteService::MOTIF_GAIN . ' (+' . $analyse['gain'] . ' XP)');
        }
        $this->noter($personnage, 'pretrise', $niveaux, null, 'Prêtrise ajoutée pour ' . $analyse['cout'] . ' XP');
        if ($this->apply) {
            $restants = $this->pretriseManquante->appliquer($personnage, $analyse);
            if ([] !== $restants) {
                $this->noter($personnage, 'anomalie', implode(', ', $restants), null, 'XP insuffisante au moment de l\'achat : niveaux non achetés, prières conservées');

                return true;
            }
        }

        if ($this->avecRetraits) {
            foreach ($this->correction->prieresHorsReligionFervente($personnage) as $priere) {
                $this->noter($personnage, 'retirer', (string) $priere->getNiveau(), $priere, self::MOTIF_PRETRISE_AJOUTEE);
                if ($this->apply) {
                    $personnage->removePriere($priere);
                }
            }
        }

        return true;
    }

    private function noter(Personnage $personnage, string $action, string $niveau, ?Priere $priere, string $motif): void
    {
        ++$this->bilan[$action];
        $this->rows[] = [
            $personnage->getId(),
            $personnage->getNom(),
            $personnage->getClasse()?->getId(),
            $action,
            $niveau,
            $priere?->getLabel() ?? '-',
            $priere?->getSphere()->getLabel() ?? '-',
            $motif,
        ];
    }

    /** @param array{action: string, niveau: int, priere: ?Priere, motif: string} $action */
    private function appliquer(Personnage $personnage, array $action): void
    {
        $priere = $action['priere'];
        if (null === $priere) {
            return;
        }

        if ('retirer' === $action['action']) {
            $personnage->removePriere($priere);

            return;
        }

        $priere->addPersonnage($personnage);
    }

    /** @return list<int> */
    private function ids(InputInterface $input): array
    {
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select('DISTINCT p.id')
            ->from(Personnage::class, 'p')
            ->leftJoin('p.prieres', 'pr')
            ->leftJoin('p.competences', 'c')
            ->leftJoin('c.competenceAttributes', 'ca')
            ->leftJoin('ca.attributeType', 'at')
            ->where('p.vivant = true')
            ->andWhere('pr.id IS NOT NULL OR at.label IN (:labels)')
            ->setParameter('labels', AttributeType::$PRIERES)
            ->orderBy('p.id', 'ASC');

        if (null !== $input->getOption('personnage')) {
            $qb->andWhere('p.id = :id')->setParameter('id', (int) $input->getOption('personnage'));
        }
        if (null !== $input->getOption('classe')) {
            $qb->andWhere('IDENTITY(p.classe) = :classe')->setParameter('classe', (int) $input->getOption('classe'));
        }

        return array_map(static fn (array $row): int => (int) $row['id'], $qb->getQuery()->getArrayResult());
    }
}
