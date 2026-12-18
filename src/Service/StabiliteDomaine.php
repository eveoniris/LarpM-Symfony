<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\TerritoireStatut;

/**
 * Indicateur informatif de stabilité d'un domaine (règle TERR-04), calcul pur sans accès base.
 *
 * Le Suzerain doit avoir une renommée suffisante par rapport au nombre de fiefs qu'il dirige,
 * sinon tous ses fiefs sont instables. Un Palais sur le domaine réduit la renommée requise de 5 points,
 * une seule fois même s'il y a plusieurs Palais.
 */
final class StabiliteDomaine
{
    /** Identifiant de la construction « Palais » (voir StatsService::getFiefsState). */
    public const CONSTRUCTION_PALAIS_ID = 8;

    public const BONUS_PALAIS = 5;

    /** Nombre de fiefs => renommée requise. 5 fiefs ou plus : 20. */
    private const RENOMMEE_PAR_NB_FIEFS = [
        0 => 0,
        1 => 5,
        2 => 8,
        3 => 11,
        4 => 15,
        5 => 20,
    ];

    public function renommeRequise(int $nbFiefs, bool $palais): int
    {
        $base = self::RENOMMEE_PAR_NB_FIEFS[max(0, min($nbFiefs, 5))];

        return max(0, $base - ($palais ? self::BONUS_PALAIS : 0));
    }

    public function statut(int $renomme, int $nbFiefs, bool $palais): TerritoireStatut
    {
        return $renomme < $this->renommeRequise($nbFiefs, $palais) ? TerritoireStatut::INSTABLE : TerritoireStatut::STABLE;
    }
}
