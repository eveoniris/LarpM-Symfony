<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Nature d'une demande de données personnelles (RGPD) faite par un utilisateur.
 */
enum DemandeDonneesType: string
{
    /** Export des données (accès et portabilité). */
    case EXPORT = 'export';

    /** Effacement de certains blocs de données choisis par la personne. */
    case EFFACEMENT_PARTIEL = 'effacement_partiel';

    /** Effacement de tous les blocs possibles et clôture du compte. */
    case EFFACEMENT_TOTAL = 'effacement_total';

    /** Désactivation du compte sans effacement (limitation du traitement). */
    case DESACTIVATION = 'desactivation';

    /**
     * Anonymisation d'un compte inactif par la purge automatique (app:comptes:purger) : jamais demandée
     * par la personne, la ligne sert de registre et naît déjà exécutée.
     */
    case INACTIVITE = 'inactivite';

    public function libelle(): string
    {
        return match ($this) {
            self::EXPORT => 'Export de mes données',
            self::EFFACEMENT_PARTIEL => 'Effacement partiel',
            self::EFFACEMENT_TOTAL => 'Effacement total et clôture du compte',
            self::DESACTIVATION => 'Désactivation du compte',
            self::INACTIVITE => 'Anonymisation pour inactivité',
        };
    }

    /** Vrai si la demande supprime ou anonymise des données. */
    public function efface(): bool
    {
        return self::EFFACEMENT_PARTIEL === $this || self::EFFACEMENT_TOTAL === $this || self::INACTIVITE === $this;
    }

    /** Vrai si la personne peut choisir ce type sur la page « Mes données ». */
    public function proposable(): bool
    {
        return self::INACTIVITE !== $this;
    }

    /** @return list<self> types proposés sur la page « Mes données » */
    public static function proposables(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $type): bool => $type->proposable()));
    }
}
