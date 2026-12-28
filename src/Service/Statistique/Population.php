<?php

declare(strict_types=1);

namespace App\Service\Statistique;

use Doctrine\ORM\QueryBuilder;

/**
 * Règle de population commune à toutes les statistiques (issue 272, décisions D3 et D4).
 *
 * - Les aides de camp (billet qui ne compte pas dans les places) ne sont jamais comptés.
 * - Les chiffres de personnages excluent en plus les PNJ et les personnages morts.
 *
 * La détection PNJ reproduit Billet::isPnj() : stripos(label, 'PNJ') > 0, donc un libellé qui
 * commence par « PNJ » n'est pas reconnu.
 *
 * Les méthodes ajoutent des andWhere() : les appeler après le where() de la requête.
 */
final class Population
{
    public const string SQL_PNJ = "LOCATE('PNJ', %s.label) > 1";

    /**
     * Exclut les aides de camp. Un participant sans billet est compté.
     */
    public static function participants(QueryBuilder $qb, string $participant = 'part', string $billet = 'b'): QueryBuilder
    {
        return $qb
            ->leftJoin($participant . '.billet', $billet)
            ->andWhere(\sprintf('%1$s.id IS NULL OR %1$s.compteDansPlaces = true', $billet));
    }

    /**
     * Restreint aux participations PJ de personnages vivants, hors aides de camp.
     * « Vivant » est l'état d'aujourd'hui : les GN passés sont donc approximatifs.
     */
    public static function personnages(
        QueryBuilder $qb,
        string $participant = 'part',
        string $personnage = 'p',
        string $billet = 'b',
    ): QueryBuilder {
        return self::participants($qb, $participant, $billet)
            ->andWhere(\sprintf('%1$s.id IS NULL OR NOT (%2$s)', $billet, \sprintf(self::SQL_PNJ, $billet)))
            ->andWhere($personnage . '.vivant = true');
    }
}
