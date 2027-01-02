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

    /**
     * Coordonnées d'un point GeoJSON, null s'il n'est pas valide.
     *
     * @return array{float, float}|null
     */
    public function lirePoint(string $geojson): ?array
    {
        if (!$this->estValide($geojson, ['Point'])) {
            return null;
        }

        /** @var array{geometry: array{coordinates: array{float|int, float|int}}} $feature */
        $feature = json_decode($geojson, associative: true);
        [$x, $y] = $feature['geometry']['coordinates'];

        return [round((float) $x, 4), round((float) $y, 4)];
    }

    /**
     * Coordonnées saisies à la main, « x, y » ou « [x, y] » comme dans un GeoJSON. Null si elles ne sont pas valides.
     *
     * @return array{float, float}|null
     */
    public function lireCoordonnees(string $texte): ?array
    {
        $texte = trim($texte);
        $point = json_decode(str_starts_with($texte, '[') ? $texte : '[' . $texte . ']', associative: true);
        if (!\is_array($point) || 2 !== \count($point) || !$this->estPoint($point)) {
            return null;
        }

        /** @var array{float|int, float|int} $point */
        return [round((float) $point[0], 4), round((float) $point[1], 4)];
    }

    /**
     * Distance entre un point et un tracé, en unités de carte. 0 à l'intérieur d'un polygone.
     *
     * Les deux GeoJSON doivent avoir été validés par estValide.
     */
    public function distance(string $point, string $trace): float
    {
        /** @var array{geometry: array{coordinates: array{float, float}}} $feature */
        $feature = json_decode($point, associative: true, flags: \JSON_THROW_ON_ERROR);
        [$x, $y] = $feature['geometry']['coordinates'];
        /** @var array{geometry: array{type: string, coordinates: array<array-key, mixed>}} $feature */
        $feature = json_decode($trace, associative: true, flags: \JSON_THROW_ON_ERROR);
        $coordonnees = $feature['geometry']['coordinates'];

        $polygones = match ($feature['geometry']['type']) {
            'LineString' => [[$coordonnees]],
            'Polygon' => [$coordonnees],
            'MultiPolygon' => $coordonnees,
            default => [],
        };
        $distance = \INF;
        /** @var list<list<array{float, float}>> $lignes */
        foreach ($polygones as $lignes) {
            if ('LineString' !== $feature['geometry']['type'] && $this->estDedans($x, $y, $lignes)) {
                return 0.0;
            }
            foreach ($lignes as $ligne) {
                $distance = min($distance, $this->distanceLigne($x, $y, $ligne));
            }
        }

        return $distance;
    }

    /** @param list<list<array{float, float}>> $anneaux contour puis trous */
    private function estDedans(float $x, float $y, array $anneaux): bool
    {
        $dedans = false;
        foreach ($anneaux as $anneau) {
            for ($i = 1, $nombre = \count($anneau); $i < $nombre; ++$i) {
                [$xa, $ya] = $anneau[$i - 1];
                [$xb, $yb] = $anneau[$i];
                if ($ya > $y !== $yb > $y && $x < ($xa + ((($xb - $xa) * ($y - $ya)) / ($yb - $ya)))) {
                    $dedans = !$dedans;
                }
            }
        }

        return $dedans;
    }

    /** @param list<array{float, float}> $ligne */
    private function distanceLigne(float $x, float $y, array $ligne): float
    {
        $distance = \INF;
        for ($i = 1, $nombre = \count($ligne); $i < $nombre; ++$i) {
            [$xa, $ya] = $ligne[$i - 1];
            $dx = $ligne[$i][0] - $xa;
            $dy = $ligne[$i][1] - $ya;
            $longueur = $dx ** 2 + $dy ** 2;
            $t = $longueur > 0 ? max(0.0, min(1.0, ((($x - $xa) * $dx) + (($y - $ya) * $dy)) / $longueur)) : 0.0;
            $distance = min($distance, hypot($x - $xa - ($t * $dx), $y - $ya - ($t * $dy)));
        }

        return $distance;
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
