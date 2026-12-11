<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Personnage;
use App\Enum\CompetenceFamilyType;
use App\Enum\TriggerType;
use App\Service\Competence\AlchimieService;
use App\Service\Competence\ArtisantService;
use App\Service\Competence\MagieService;
use App\Service\Competence\PretriseService;

/**
 * ANO-12 : choix en attente (déclencheur) qu'aucune compétence du personnage ne donne plus.
 *
 * Seuls les déclencheurs propres à une famille sont vérifiés (potions, sorts, domaines de magie, prières,
 * technologies), d'après les règles de chaque famille (getRules) : le personnage doit avoir la famille au moins au plus
 * petit niveau qui donne ce déclencheur. Les langues sont exclues : l'origine, le groupe et les bonus en donnent aussi.
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
class DeclencheursOrphelinsService
{
    /** Service de famille => type de famille. */
    private const array FAMILLES = [
        AlchimieService::class => CompetenceFamilyType::ALCHEMY,
        ArtisantService::class => CompetenceFamilyType::CRAFTSMANSHIP,
        MagieService::class => CompetenceFamilyType::MAGIC,
        PretriseService::class => CompetenceFamilyType::PRIESTHOOD,
    ];

    /** @var array<string, array{famille: CompetenceFamilyType, niveau: int}>|null déclencheur => niveau minimum */
    private ?array $regles = null;

    public function __construct(
        private readonly CompetenceService $competenceService,
    ) {
    }

    /**
     * Déclencheurs en attente sans la compétence qui les donne, par libellé (avec leur nombre).
     *
     * @return array<string, int>
     */
    public function orphelins(Personnage $personnage): array
    {
        $regles = $this->regles();
        $niveaux = $this->niveauxParFamille($personnage);
        $orphelins = [];
        foreach ($personnage->getPersonnageTriggers() as $declencheur) {
            if ($declencheur->isDone() || $declencheur->isDeleted()) {
                continue;
            }

            $tag = $declencheur->getTag();
            $tag = $tag instanceof TriggerType ? $tag->value : (string) $tag;
            $regle = $regles[$tag] ?? null;
            if (null !== $regle && ($niveaux[$regle['famille']->value] ?? 0) < $regle['niveau']) {
                $orphelins[$tag] = ($orphelins[$tag] ?? 0) + 1;
            }
        }

        return $orphelins;
    }

    /**
     * Plus haut niveau acquis par type de famille. Comparaison par type (libellé) et non par id de famille, comme
     * Personnage::isPretreSansReligionFervente.
     *
     * @return array<string, int>
     */
    private function niveauxParFamille(Personnage $personnage): array
    {
        $niveaux = [];
        foreach ($personnage->getCompetences() as $competence) {
            $type = $competence->getCompetenceFamily()?->getCompetenceFamilyType();
            if (null !== $type) {
                $niveaux[$type->value] = max($niveaux[$type->value] ?? 0, (int) $competence->getLevel()?->getIndex());
            }
        }

        return $niveaux;
    }

    /** @return array<string, array{famille: CompetenceFamilyType, niveau: int}> */
    private function regles(): array
    {
        if (null !== $this->regles) {
            return $this->regles;
        }

        $this->regles = [];
        foreach (self::FAMILLES as $classe => $famille) {
            /** @var AlchimieService|ArtisantService|MagieService|PretriseService $service */
            $service = $this->competenceService->getService($classe);
            foreach ($service->getRules() as $niveau => $declencheurs) {
                foreach (array_keys($declencheurs) as $tag) {
                    $actuel = $this->regles[$tag]['niveau'] ?? null;
                    if (null === $actuel || $niveau < $actuel) {
                        $this->regles[$tag] = ['famille' => $famille, 'niveau' => (int) $niveau];
                    }
                }
            }
        }

        return $this->regles;
    }
}
