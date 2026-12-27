<?php

declare(strict_types=1);

namespace App\Service\Statistique;

/**
 * Indicateurs de la page /statistique/inscriptions (issue 272, lot 1).
 */
final readonly class Inscriptions implements TableauxStatistiques
{
    public function tableaux(array $gns): array
    {
        return [];
    }
}
