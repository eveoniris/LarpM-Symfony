<?php

declare(strict_types=1);

namespace App\Service\Statistique;

use App\Entity\Gn;

/**
 * Point d'extension d'une page de statistiques : un service par page.
 */
interface TableauxStatistiques
{
    /**
     * @param non-empty-list<Gn> $gns GN comparés, le premier sert de référence
     *
     * @return array<string, Tableau> la clé (lettres uniquement) identifie l'export CSV
     */
    public function tableaux(array $gns): array;
}
