<?php

declare(strict_types=1);

namespace App\Service\Competence;

use App\Entity\AttributeType;
use App\Entity\Level;
use App\Entity\Priere;
use App\Enum\TriggerType;
use App\Service\CompetenceService;
use App\Service\PrieresCorrectionService;

// @mago-expect lint:cyclomatic-complexity
class PretriseService extends CompetenceService
{
    protected bool $hasBonus = true;

    /**
     * Ajoute toutes les prières de niveau de sa compétence
     * liées aux sphères de sa religion fervente ou fanatique.
     */
    public function give(): void
    {
        // ajoute toutes les prières de niveau de sa compétence liées aux sphères de sa religion fervente ou fanatique
        $religion = $this->getPersonnage()->getMainReligion();

        if (!$religion) {
            return;
        }

        // une religion seulement Pratiquant ne donne pas de prières : elles viendront au choix Fervent ou Fanatique
        $personnage = $this->getPersonnage();
        $spheres = $personnage->isFervent() || $personnage->isFanatique() ? $religion->getSpheres() : [];

        foreach ($spheres as $sphere) {
            $competenceIndex = $this->getCompetence()->getLevel()?->getIndex();
            /** @var Priere $priere */
            foreach ($sphere->getPrieres() as $priere) {
                if (!(!$this->getPersonnage()->hasPriere($priere) && $priere->getNiveau() <= $competenceIndex)) {
                    continue;
                }

                $priere->addPersonnage($this->getPersonnage());
                $this->getPersonnage()->addPriere($priere);
            }
        }

        // TODO Filter by available

        $this->applyRules($this->getRules());
    }

    /** @return array<int, array<string, int>> */
    public function getRules(): array
    {
        return [
            // Initié : Vous connaissez le niveau fervent d'une Religion supplémentaire.
            // Expert : Vous connaissez le niveau Fervent de deux Religions supplémentaires.
            // Maitre : Vous connaissez le niveau Fervent de trois Religions supplémentaires.

            // Permet à un prêtre de choisir des infos de descriptions de religions qu'il ne connait pas
            Level::NIVEAU_2 => [TriggerType::PRETRISE_INITIE->value => 1],
            Level::NIVEAU_3 => [TriggerType::PRETRISE_INITIE->value => 2],
            Level::NIVEAU_4 => [TriggerType::PRETRISE_INITIE->value => 3],
        ];
    }

    /**
     * Retire les déclencheurs du niveau et les prières qu'il permettait : la compétence est déjà retirée du personnage,
     * le quota (attributs « Prière N » des compétences restantes) a donc baissé. Seuls les niveaux de prière que
     * donnait la compétence retirée sont touchés ; au-delà du quota, les prières hors religion Fervent/Fanatique
     * partent d'abord. Un excédent sans prière désignable reste signalé sur la page des anomalies (ANO-04e).
     */
    public function remove(): void
    {
        $this->removeRules($this->getRules());

        $niveaux = $this->niveauxDePrieresDonnes();
        if ([] === $niveaux) {
            return;
        }

        $personnage = $this->getPersonnage();
        foreach ((new PrieresCorrectionService())->analyser($personnage) as $action) {
            if ('retirer' === $action['action'] && null !== $action['priere'] && \in_array($action['niveau'], $niveaux, strict: true)) {
                $personnage->removePriere($action['priere']);
                $action['priere']->removePersonnage($personnage);
            }
        }
    }

    /** @return list<int> niveaux de prière (1 à 4) dont la compétence retirée donnait un quota */
    private function niveauxDePrieresDonnes(): array
    {
        $niveaux = [];
        foreach (AttributeType::$PRIERES as $index => $attribut) {
            if ((int) $this->getCompetence()?->getAttributeValue($attribut) > 0) {
                $niveaux[] = $index + 1;
            }
        }

        return $niveaux;
    }

    public function validateApprendre(): void
    {
        // le personnage doit avoir une religion au niveau fervent ou fanatique
        if (
            !$this->getPersonnage()->isCreation() // Todo voir pour forcer le choix de religion et niveau si la classe offre Prêtrise
            && !$this->getPersonnage()->isFervent()
            && !$this->getPersonnage()->isFanatique()
        ) {
            $this->addError('Pour obtenir la compétence Prêtrise, vous devez être FERVENT ou FANATIQUE', self::ERR_CODE_LEARN);
        }
    }
}
