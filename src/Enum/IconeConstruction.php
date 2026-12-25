<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Icône d'une construction sur la Magna Carta.
 *
 * Les fichiers sont dans public/img/magna-carta : `quartiers/<valeur>.png` pour les constructions de la roue
 * dessinée sur la carte, `batiments/<valeur>.png` pour les autres. Voir docs/carte-magna-carta.md pour les remplacer.
 */
enum IconeConstruction: string
{
    case COMPTOIR = 'comptoir';
    case PORT = 'port';
    case MURAILLE = 'muraille';
    case FORTERESSE = 'forteresse';
    case BASTION = 'bastion';
    case MERVEILLE = 'merveille';
    case PALAIS = 'palais';
    case ROUTE = 'route';
    case SANCTUAIRE = 'sanctuaire';
    case TEMPLE = 'temple';

    public function getLabel(): string
    {
        return match ($this) {
            self::COMPTOIR => 'Comptoir',
            self::PORT => 'Port',
            self::MURAILLE => 'Murailles',
            self::FORTERESSE => 'Forteresse',
            self::BASTION => 'Bastion',
            self::MERVEILLE => 'Merveille',
            self::PALAIS => 'Palais',
            self::ROUTE => 'Route',
            self::SANCTUAIRE => 'Sanctuaire',
            self::TEMPLE => 'Temple',
        };
    }

    /** La construction a sa place dans la roue dessinée sur la carte (les autres ne figurent que dans le détail du fief). */
    public function estDansLaRoue(): bool
    {
        return match ($this) {
            self::COMPTOIR, self::PORT, self::MURAILLE, self::FORTERESSE, self::BASTION, self::MERVEILLE => true,
            default => false,
        };
    }

    /** Chemin de l'image, relatif à public/img/magna-carta. */
    public function getImage(): string
    {
        return ($this->estDansLaRoue() ? 'quartiers/' : 'batiments/') . $this->value . '.png';
    }
}
