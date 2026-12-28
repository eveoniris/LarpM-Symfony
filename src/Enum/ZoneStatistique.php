<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Zones de statistiques : la valeur est l'attribut de sécurité (voir StatistiqueVoter).
 * Volontairement sans préfixe ROLE_ : ce ne sont pas des rôles.
 */
enum ZoneStatistique: string
{
    case GESTION = 'STATISTIQUE_ZONE_GESTION';
    case LOGISTIQUE = 'STATISTIQUE_ZONE_LOGISTIQUE';
    case JEU = 'STATISTIQUE_ZONE_JEU';

    /**
     * Rôles qui ouvrent la zone. ROLE_ADMIN les hérite tous (security.yaml).
     *
     * @return list<Role>
     */
    public function roles(): array
    {
        return [
            Role::STATISTIQUE,
            ...match ($this) {
                self::GESTION => [Role::ORGA, Role::GESTION],
                self::LOGISTIQUE => [Role::ORGA, Role::STOCK],
                self::JEU => [Role::SCENARISTE, Role::REGLE],
            },
        ];
    }
}
