<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Personnage;
use App\Entity\PersonnageLignee;
use App\Enum\FiliationVisibilite;
use App\Enum\Role;
use App\Repository\PersonnageRepository;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Qui voit quel lien de filiation (personnages_lignee). La règle d'un lien est dans PersonnageLignee::parentVisiblePar.
 *
 * - Scénaristes et orgas : tous les liens.
 * - PUBLIC : visible de tout observateur.
 * - SECRET : visible seulement des deux personnages du lien (le parent et l'enfant), sans transitivité :
 *   un grand-parent relié par deux liens secrets ne voit pas son petit-enfant, et inversement.
 * - SCENARISTE : caché à tous les joueurs, y compris au parent et à l'enfant.
 */
final readonly class FiliationVisibiliteService
{
    /** Nombre de générations de descendants affichées */
    private const PROFONDEUR_MAX = 5;

    public function __construct(
        private Security $security,
        private PersonnageRepository $personnageRepository,
    ) {
    }

    public function vueComplete(): bool
    {
        return $this->security->isGranted(Role::SCENARISTE->value) || $this->security->isGranted(Role::ORGA->value);
    }

    /**
     * Filiation d'un personnage telle que la voit l'utilisateur courant sur la fiche de ce personnage
     * (un joueur ne consulte que la fiche de son propre personnage : il est l'observateur).
     *
     * @return array{
     *     vueComplete: bool,
     *     lignages: list<array{lien: PersonnageLignee, parents: list<array{personnage: Personnage, visibilite: FiliationVisibilite}>}>,
     *     enfants: list<array<string, mixed>>,
     *     enfantsMasques: list<int>,
     *     parentsMasques: list<int>
     * }
     */
    public function filiation(Personnage $personnage): array
    {
        $vueComplete = $this->vueComplete();

        $lignages = [];
        $parentsMasques = [];
        foreach ($personnage->getPersonnageLignee() as $lien) {
            $parents = [];
            foreach ([1, 2] as $cote) {
                $parent = 1 === $cote ? $lien->getParent1() : $lien->getParent2();
                if (!$parent instanceof Personnage) {
                    continue;
                }
                if ($lien->parentVisiblePar($cote, $personnage, $vueComplete)) {
                    $parents[] = ['personnage' => $parent, 'visibilite' => $lien->visibiliteDuParent($cote)];
                    continue;
                }
                $parentsMasques[] = (int) $parent->getId();
            }
            // Un lien dont aucun parent n'est visible ne montre pas non plus sa lignée ; un lien sans parent suit parent1Visibilite.
            $sansParent = null === $lien->getParent1() && null === $lien->getParent2();
            $lignePublique = $sansParent && FiliationVisibilite::PUBLIC === $lien->getParent1Visibilite();
            if ([] !== $parents || $lignePublique || $vueComplete) {
                $lignages[] = ['lien' => $lien, 'parents' => $parents];
            }
        }

        [$enfants, $enfantsMasques] = $this->descendants($personnage, $personnage, $vueComplete, [spl_object_id($personnage) => true]);

        return [
            'vueComplete' => $vueComplete,
            'lignages' => $lignages,
            'enfants' => $enfants,
            // Un enfant visible par un autre lien n'est pas masqué
            'enfantsMasques' => array_values(array_diff($enfantsMasques, array_map(static fn (array $enfant): int => (int) $enfant['personnage']->getId(), $enfants))),
            'parentsMasques' => array_values(array_unique($parentsMasques)),
        ];
    }

    /**
     * Héritiers visibles de $parent, puis les leurs. La visibilité se juge pour le personnage de la
     * fiche ($observateur) : un lien caché arrête la branche, sans le signaler plus bas.
     *
     * @param array<int, true> $chemin personnages déjà sur la branche (évite les boucles)
     *
     * @return array{list<array<string, mixed>>, list<int>} les visibles et les identifiants masqués
     */
    private function descendants(Personnage $parent, Personnage $observateur, bool $vueComplete, array $chemin): array
    {
        $visibles = [];
        $masques = [];
        /** @var list<PersonnageLignee> $liens */
        $liens = $this->personnageRepository->findDescendants($parent);
        foreach ($liens as $lien) {
            $enfant = $lien->getPersonnage();
            if (!$enfant instanceof Personnage || isset($chemin[spl_object_id($enfant)])) {
                continue;
            }
            $cote = $lien->getParent1()?->getId() === $parent->getId() ? 1 : 2;
            if (!$lien->parentVisiblePar($cote, $observateur, $vueComplete)) {
                $masques[] = (int) $enfant->getId();
                continue;
            }

            $suite = [];
            if (\count($chemin) < self::PROFONDEUR_MAX) {
                [$suite] = $this->descendants($enfant, $observateur, $vueComplete, $chemin + [spl_object_id($enfant) => true]);
            }
            $visibles[] = [
                'personnage' => $enfant,
                'visibilite' => $lien->visibiliteDuParent($cote),
                'descendants' => $suite,
            ];
        }

        return [$visibles, $masques];
    }
}
