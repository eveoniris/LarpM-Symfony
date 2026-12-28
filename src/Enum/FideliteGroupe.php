<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Fidélité d'un joueur à son groupe (issue 272, décision D10).
 */
enum FideliteGroupe: string
{
    case FIDELE = 'Fidèle';
    case FAUTE_DE_MIEUX = 'Faute de mieux';
    case OPPORTUNISTE = 'Opportuniste';
    case NOUVEAU = 'Nouveau';
    case A_CHANGE = 'A changé de groupe';

    /**
     * @param non-empty-list<int|null> $historique un élément par GN, du plus ancien à celui évalué :
     *                                             l'id du groupe rejoint, ou null si le joueur n'en avait pas.
     *                                             Le dernier élément est le groupe du GN évalué.
     */
    public static function pour(array $historique): self
    {
        $actuel = array_pop($historique);

        // Les GN d'avant la première participation ne sont pas des GN manqués.
        while ([] !== $historique && null === $historique[0]) {
            array_shift($historique);
        }

        if ([] === $historique) {
            return self::NOUVEAU;
        }

        $autres = array_filter($historique, static fn (?int $groupe): bool => null !== $groupe && $groupe !== $actuel);
        if ([] === $autres) {
            return \in_array(null, $historique, true) ? self::FAUTE_DE_MIEUX : self::FIDELE;
        }

        // Revenu : le groupe actuel apparaît avant un passage dans un autre groupe.
        $premierPassage = array_search($actuel, $historique, true);

        return false !== $premierPassage && $premierPassage < array_key_last($autres) ? self::OPPORTUNISTE : self::A_CHANGE;
    }
}
