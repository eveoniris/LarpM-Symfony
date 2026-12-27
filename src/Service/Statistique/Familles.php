<?php

declare(strict_types=1);

namespace App\Service\Statistique;

/**
 * Indicateurs de la page /statistique/familles (issue 272, lot 3).
 */
final readonly class Familles implements TableauxStatistiques
{
    public function tableaux(array $gns): array
    {
        return [];
    }
}
