<?php

declare(strict_types=1);

namespace App\Enum;

/** État d'un navire pendant un opus. Seul un navire à flot est repris à l'opus suivant. */
enum NavireEtat: string
{
    case A_FLOT = 'a_flot';
    case COULE = 'coule';
    case DETRUIT = 'detruit';

    public function getLabel(): string
    {
        return match ($this) {
            self::A_FLOT => 'À flot',
            self::COULE => 'Coulé',
            self::DETRUIT => 'Détruit',
        };
    }
}
