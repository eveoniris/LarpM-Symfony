<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Sort d'un personnage dans une demande d'effacement de données personnelles.
 * La suppression pure et simple d'un personnage n'est pas proposée ici : elle relève des orgas.
 */
enum PersonnageChoix: string
{
    /** Le personnage reste tel quel, lié au compte. */
    case CONSERVER = 'conserver';

    /** Le personnage est détaché du compte, ses textes restent. */
    case DELIER = 'delier';

    /** Détaché du compte, nom remplacé par « Personnage #id », photo et textes retirés. */
    case ANONYMISER = 'anonymiser';

    /** Seuls les textes liés sont retirés (background, matériel, photo). */
    case SUPPRIMER_TEXTES = 'supprimer_textes';

    public function libelle(): string
    {
        return match ($this) {
            self::CONSERVER => 'Conserver tel quel',
            self::DELIER => 'Délier de mon compte',
            self::ANONYMISER => 'Anonymiser',
            self::SUPPRIMER_TEXTES => 'Supprimer les textes liés',
        };
    }

    /** Vrai si le choix est bloqué tant que le joueur de l'héritier n'a pas fait la même demande. */
    public function bloqueSiHeritier(): bool
    {
        return self::ANONYMISER === $this;
    }
}
