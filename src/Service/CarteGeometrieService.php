<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Contrôle des tracés GeoJSON envoyés par la carte du monde.
 */
class CarteGeometrieService
{
    /** Limites du repère de la carte (x de 0 à 256, y de -180 à 0), avec une marge pour les tracés qui débordent. */
    private const int X_MIN = -10;
    private const int X_MAX = 266;
    private const int Y_MIN = -190;
    private const int Y_MAX = 10;

    /** @param list<string> $types types de géométrie acceptés */
    public function estValide(string $geojson, array $types, ?int $nombrePoints = null): bool
    {
        $feature = json_decode($geojson, associative: true);
        if (!\is_array($feature) || 'Feature' !== ($feature['type'] ?? null) || !\is_array($feature['geometry'] ?? null)) {
            return false;
        }

        $type = $feature['geometry']['type'] ?? null;
        $coordonnees = $feature['geometry']['coordinates'] ?? null;
        if (!\in_array($type, $types, strict: true) || !\is_array($coordonnees)) {
            return false;
        }

        return match ($type) {
            'Point' => $this->estPoint($coordonnees),
            'LineString' => $this->estLigne($coordonnees, 2) && (null === $nombrePoints || \count($coordonnees) === $nombrePoints),
            'Polygon' => $this->estPolygone($coordonnees),
            'MultiPolygon' => [] !== $coordonnees && array_all($coordonnees, fn (mixed $polygone): bool => $this->estPolygone($polygone)),
            default => false,
        };
    }

    private function estPolygone(mixed $anneaux): bool
    {
        return \is_array($anneaux) && [] !== $anneaux && array_all($anneaux, fn (mixed $anneau): bool => $this->estLigne($anneau, 4) && array_first($anneau) === array_last($anneau));
    }

    private function estLigne(mixed $points, int $minimum): bool
    {
        return \is_array($points) && \count($points) >= $minimum && array_all($points, fn (mixed $point): bool => $this->estPoint($point));
    }

    private function estPoint(mixed $point): bool
    {
        if (!\is_array($point) || !array_is_list($point) || \count($point) < 2) {
            return false;
        }

        [$x, $y] = $point;

        return (\is_int($x) || \is_float($x)) && (\is_int($y) || \is_float($y)) && $x >= self::X_MIN && $x <= self::X_MAX && $y >= self::Y_MIN && $y <= self::Y_MAX;
    }
}
