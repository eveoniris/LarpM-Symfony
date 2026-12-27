<?php

declare(strict_types=1);

namespace App\Service\Statistique;

/**
 * Indicateurs de la page /statistique/groupes (issue 272, lot 2).
 */
final readonly class Groupes implements TableauxStatistiques
{
    public function tableaux(array $gns): array
    {
        return [];
    }
}
