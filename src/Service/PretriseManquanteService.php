<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Competence;
use App\Entity\Personnage;
use App\Enum\CompetenceFamilyType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Personnages qui ont des prières sans la compétence Prêtrise du niveau (ajouts manuels) : achète en XP les niveaux de
 * Prêtrise manquants jusqu'à celui de leur plus haute prière. Un PNJ sans assez d'XP reçoit d'abord un gain spécial
 * du montant manquant ; un joueur sans assez d'XP est seulement signalé (anomalie), rien n'est modifié.
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
class PretriseManquanteService
{
    public const string MOTIF_GAIN = 'Correction bug de religion : Prêtrise manquante';

    /** @var array<int, Competence>|null compétences Prêtrise par index de niveau */
    private ?array $pretrises = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CompetenceService $competenceService,
    ) {
    }

    /**
     * @return array{statut: 'aucun'|'achat'|'gain'|'anomalie', niveaux: list<int>, cout: int, gain: int, motif: string}
     */
    public function analyser(Personnage $personnage): array
    {
        [$niveauPossede, $plusHautePriere] = $this->plage($personnage);
        $niveaux = $plusHautePriere > $niveauPossede ? range($niveauPossede + 1, $plusHautePriere) : [];
        $resultat = ['statut' => 'aucun', 'niveaux' => $niveaux, 'cout' => 0, 'gain' => 0, 'motif' => ''];
        if ([] === $niveaux) {
            return $resultat;
        }

        $absents = array_values(array_diff($niveaux, array_keys($this->pretrises())));
        if ([] !== $absents) {
            return ['statut' => 'anomalie', 'motif' => 'Prêtrise de niveau ' . implode(', ', $absents) . ' absente de la base'] + $resultat;
        }

        $cout = 0;
        foreach ($this->niveauxManquants($personnage) as $competence) {
            $cout += $this->service($personnage, $competence)->getCompetenceCout();
        }

        $manque = max(0, $cout - $personnage->getXp());
        $statut = match (true) {
            0 === $manque => 'achat',
            $personnage->isPnj() => 'gain',
            default => 'anomalie',
        };
        $motif = 'anomalie' === $statut ? 'XP insuffisante pour la Prêtrise : coût ' . $cout . ', XP ' . $personnage->getXp() : '';

        return ['statut' => $statut, 'cout' => $cout, 'gain' => 'gain' === $statut ? $manque : 0, 'motif' => $motif] + $resultat;
    }

    /**
     * Achète les niveaux dans l'ordre. Le coût est recalculé avant chaque niveau (un achat peut consommer des
     * apprentissages) : un PNJ reçoit le gain spécial du manque, un joueur s'arrête là. Ne fait rien pour une anomalie.
     *
     * @param array{statut: 'aucun'|'achat'|'gain'|'anomalie', niveaux: list<int>, cout: int, gain: int, motif: string} $analyse
     * @return list<int> niveaux qui n'ont pas pu être achetés faute d'XP
     */
    public function appliquer(Personnage $personnage, array $analyse): array
    {
        if (!\in_array($analyse['statut'], ['achat', 'gain'], strict: true)) {
            return [];
        }

        $competences = $this->niveauxManquants($personnage);
        foreach ($competences as $rang => $competence) {
            $service = $this->service($personnage, $competence);
            $cout = $service->getCompetenceCout();
            $manque = $cout - $personnage->getXp();
            if ($manque > 0 && !$personnage->isPnj()) {
                return array_map(static fn (Competence $c): int => (int) $c->getLevel()?->getIndex(), \array_slice($competences, $rang));
            }
            if ($manque > 0) {
                $service->giveXP($manque, self::MOTIF_GAIN);
            }
            $service->addCompetenceSansPrerequis($cout);
        }

        return [];
    }

    /**
     * Niveaux de Prêtrise à acheter, du plus bas au plus haut : au-dessus du niveau possédé, jusqu'à la plus haute
     * prière. Vide si l'un d'eux manque en base (signalé en anomalie par analyser()).
     *
     * @return list<Competence>
     */
    public function niveauxManquants(Personnage $personnage): array
    {
        [$niveauPossede, $plusHautePriere] = $this->plage($personnage);

        $competences = [];
        for ($niveau = $niveauPossede + 1; $niveau <= $plusHautePriere; ++$niveau) {
            $competence = $this->pretrises()[$niveau] ?? null;
            if (null === $competence) {
                return [];
            }
            $competences[] = $competence;
        }

        return $competences;
    }

    /** @return array{int, int} niveau de Prêtrise possédé, niveau de la plus haute prière */
    private function plage(Personnage $personnage): array
    {
        $plusHautePriere = 0;
        foreach ($personnage->getPrieres() as $priere) {
            $plusHautePriere = max($plusHautePriere, $priere->getNiveau());
        }

        $niveauPossede = 0;
        foreach ($personnage->getCompetences() as $competence) {
            if (CompetenceFamilyType::PRIESTHOOD !== $competence->getCompetenceFamily()?->getCompetenceFamilyType()) {
                continue;
            }
            $niveauPossede = max($niveauPossede, (int) $competence->getLevel()?->getIndex());
        }

        return [$niveauPossede, $plusHautePriere];
    }

    /** Oublie les compétences Prêtrise en cache (à appeler après un clear de l'EntityManager). */
    public function reinitialiser(): void
    {
        $this->pretrises = null;
    }

    private function service(Personnage $personnage, Competence $competence): CompetenceService
    {
        return $this->competenceService->getCompetenceService($competence)->setPersonnage($personnage);
    }

    /** @return array<int, Competence> */
    private function pretrises(): array
    {
        if (null === $this->pretrises) {
            $this->pretrises = [];
            /** @var list<Competence> $competences */
            $competences = $this->entityManager->getRepository(Competence::class)->createQueryBuilder('c')->getQuery()->getResult();
            foreach ($competences as $competence) {
                if (CompetenceFamilyType::PRIESTHOOD === $competence->getCompetenceFamily()?->getCompetenceFamilyType()) {
                    $this->pretrises[(int) $competence->getLevel()?->getIndex()] = $competence;
                }
            }
        }

        return $this->pretrises;
    }
}
