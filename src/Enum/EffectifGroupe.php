<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * État des effectifs d'un groupe (issue 272, décision D11), hors aides de camp.
 * Les cas sont déclarés du plus préoccupant au moins préoccupant.
 */
enum EffectifGroupe: string
{
    case CRITIQUE = 'Critique';
    case SOUS_EFFECTIF = 'Sous-effectif';
    case A_COMPLETER = 'À compléter';
    case CORRECT = 'Correct';
    case COMPLET = 'Complet';

    private const int SEUIL_CRITIQUE = 6;
    private const int SEUIL_SOUS_EFFECTIF = 10;
    private const int PETIT_GROUPE = 10;
    private const int GRAND_GROUPE = 12;

    /**
     * L'ordre des tests fait partie de la règle.
     */
    public static function pour(int $joueurs, int $places): self
    {
        if ($joueurs < self::SEUIL_CRITIQUE) {
            return self::CRITIQUE;
        }

        // 0 = nombre de places non renseigné : seuls les seuils en joueurs s'appliquent
        if ($places > 0 && $places <= self::PETIT_GROUPE) {
            return $joueurs >= $places ? self::COMPLET : self::A_COMPLETER;
        }

        if ($joueurs < self::SEUIL_SOUS_EFFECTIF || $places > self::GRAND_GROUPE && (2 * $joueurs) <= $places) {
            return self::SOUS_EFFECTIF;
        }

        return $places > 0 && $joueurs >= $places ? self::COMPLET : self::CORRECT;
    }

    public function rang(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
