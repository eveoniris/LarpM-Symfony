<?php

declare(strict_types=1);

namespace App\Enum;

enum PersonnageBonusSource: string
{
    use EnumTraits;

    case ESPECE = 'ESPECE';
    case ORIGINE = 'ORIGINE';
    /** Bonus donné directement par un scénariste depuis la fiche du personnage. */
    case MANUEL = 'MANUEL';
}
