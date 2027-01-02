<?php

declare(strict_types=1);

namespace App\Enum;

/** Symbole posé à la main sur la Magna Carta par un cartographe. */
enum CarteSymboleType: string
{
    case RAID = 'raid';
    case PILLAGE = 'pillage';
    case CONQUETE = 'conquete';
    case SOUTIEN = 'soutien';
    case NAVIRE = 'navire';
    case EXPLORATION = 'exploration';
    case ROUTE_COMMERCIALE = 'route_commerciale';
    case VILLE = 'ville';
    case CAPITALE = 'capitale';

    public function getLabel(): string
    {
        return match ($this) {
            self::RAID => 'Raid',
            self::PILLAGE => 'Pillage',
            self::CONQUETE => 'Conquête',
            self::SOUTIEN => 'Soutien',
            self::NAVIRE => 'Navire',
            self::EXPLORATION => "Zone d'exploration",
            self::ROUTE_COMMERCIALE => 'Grande route commerciale',
            self::VILLE => 'Ville',
            self::CAPITALE => 'Capitale',
        };
    }

    /**
     * Faux pour un symbole qu'on ne pose plus. Les navires sont enregistrés un par un (entité Navire) ; les anciens
     * symboles « navire » restent affichés et peuvent être retirés à la main.
     */
    public function estPosable(): bool
    {
        return self::NAVIRE !== $this;
    }

    /** Géométrie GeoJSON attendue. */
    public function getGeometrie(): string
    {
        return match ($this) {
            self::CONQUETE, self::SOUTIEN, self::ROUTE_COMMERCIALE => 'LineString',
            default => 'Point',
        };
    }

    /** Nombre de points imposé pour une flèche (départ, arrivée), null si libre. */
    public function getNombrePoints(): ?int
    {
        return match ($this) {
            self::CONQUETE, self::SOUTIEN => 2,
            default => null,
        };
    }

    /** Symbole replacé à chaque opus. Les autres (routes commerciales, zones d'exploration, villes) sont permanents. */
    public function estParOpus(): bool
    {
        return match ($this) {
            self::EXPLORATION, self::ROUTE_COMMERCIALE, self::VILLE, self::CAPITALE => false,
            default => true,
        };
    }

    /** Chemin de l'image, relatif à public/img/magna-carta. Null pour un symbole dessiné par le navigateur. */
    public function getImage(): ?string
    {
        return match ($this) {
            self::RAID, self::PILLAGE, self::CONQUETE, self::SOUTIEN, self::VILLE, self::CAPITALE => 'symboles/' . $this->value . '.png',
            self::NAVIRE => 'batiments/navire.png',
            self::EXPLORATION, self::ROUTE_COMMERCIALE => null,
        };
    }
}
