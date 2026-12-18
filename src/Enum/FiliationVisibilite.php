<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Visibilité d'un lien parent-enfant (personnages_lignee), réglée lien par lien par le scénariste.
 */
enum FiliationVisibilite: string
{
    use EnumTraits;

    /** Visible de tous ceux qui voient l'un des deux personnages, y compris par la généalogie. */
    case PUBLIC = 'PUBLIC';
    /** Visible seulement du parent et de l'enfant de ce lien, sans transitivité. */
    case SECRET = 'SECRET';
    /** Visible seulement des scénaristes et orgas. */
    case SCENARISTE = 'SCENARISTE';

    public function getLabel(): string
    {
        return match ($this) {
            self::PUBLIC => 'Public',
            self::SECRET => 'Secret (le parent et l\'enfant seulement)',
            self::SCENARISTE => 'Scénaristes seulement',
        };
    }
}
