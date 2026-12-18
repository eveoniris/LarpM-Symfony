<?php

declare(strict_types=1);

namespace App\Enum;

enum LevelType: string
{
    use EnumTraits;

    case APPRENTICE = 'Apprentice'; // Apprenti
    case INITIATED = 'Initiated'; // Initié
    case EXPERT = 'Expert'; // Expert
    case MASTER = 'Master'; // Maitre
    case GRAND_MASTER = 'Grand master'; // Grand Maitre

    /** Niveau correspondant à un rang (1 = Apprenti ... 5 = Grand Maître), null si hors bornes. */
    public static function getFromIndex(int $index): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->getIndex() === $index) {
                return $case;
            }
        }

        return null;
    }

    public static function getFromLabel(string $label): ?self
    {
        if ($type = self::tryFrom($label)) {
            return $type;
        }

        return self::tryFromOlder($label);
    }

    public static function tryFromOlder(string $value): ?self
    {
        return match ($value) {
            'Apprenti' => self::APPRENTICE,
            'Initié', 'InitiÃ©' => self::INITIATED,
            'Expert' => self::EXPERT,
            'Maitre', 'MaÃ®tre', 'Maître' => self::MASTER,
            'Grand Maitre', 'Grand MaÃ®tre', 'Grand Maître' => self::GRAND_MASTER,
            default => null,
        };
    }

    /**
     * Rang du niveau, identique à la colonne `index` de l'entité Level (et non à son identifiant en base).
     * Source unique de la correspondance niveau <-> rang : le rang suit l'ordre de déclaration des cas.
     */
    public function getIndex(): int
    {
        return match ($this) {
            self::APPRENTICE => 1,
            self::INITIATED => 2,
            self::EXPERT => 3,
            self::MASTER => 4,
            self::GRAND_MASTER => 5,
        };
    }

    /** @deprecated utiliser getIndex() : ce n'est pas un identifiant en base. */
    public function getId(): int
    {
        return $this->getIndex();
    }

    /** @deprecated utiliser getIndex() */
    public static function getTypeId(self $type): int
    {
        return $type->getIndex();
    }
}
