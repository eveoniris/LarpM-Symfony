<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\FiliationVisibilite;
use Doctrine\ORM\Mapping\Entity;

#[Entity]
class PersonnageLignee extends BasePersonnageLignee
{
    /**
     * Fourni la liste des descendants directs.
     */
    public function getDescendants(): null
    {
        // TODO: getDescendants

        return null;
    }

    public function visibiliteDuParent(int $cote): FiliationVisibilite
    {
        return 1 === $cote ? $this->getParent1Visibilite() : $this->getParent2Visibilite();
    }

    /**
     * Le lien entre ce personnage et son parent $cote (1 ou 2) est-il visible de $observateur ?
     * Staff : toujours. PUBLIC : toujours. SECRET : le parent et l'enfant seulement, sans transitivité.
     * SCENARISTE : jamais pour un joueur.
     */
    public function parentVisiblePar(int $cote, ?Personnage $observateur, bool $vueComplete): bool
    {
        $parent = 1 === $cote ? $this->getParent1() : $this->getParent2();
        if (!$parent instanceof Personnage) {
            return false;
        }

        return $vueComplete
        || match ($this->visibiliteDuParent($cote)) {
            FiliationVisibilite::PUBLIC => true,
            FiliationVisibilite::SECRET => $observateur instanceof Personnage && \in_array($observateur->getId(), [$parent->getId(), $this->getPersonnage()?->getId()], strict: true),
            FiliationVisibilite::SCENARISTE => false,
        };
    }

    public function getLabel(): ?string
    {
        return $this->getLignee()?->getLabel() ?? '';
    }

    public function getDescription(): ?string
    {
        return $this->getLignee()?->getDescription() ?? '';
    }
}
