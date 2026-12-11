<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\GroupeGn;
use App\Entity\Territoire;

/**
 * Bilan économique des groupes inscrits à un GN.
 *
 * Masse monétaire : richesse des groupes plus trésor des territoires qu'ils contrôlent.
 * Ressources, ingrédients et constructions : stocks des groupes plus apports des territoires,
 * classés par nombre décroissant.
 */
class EconomieService
{
    /**
     * @param iterable<GroupeGn> $groupesGn
     *
     * @return array{
     *     masseMonetaire: int,
     *     ressources: array<int, array{label: string, nombre: int, territoires: list<Territoire>}>,
     *     ingredients: array<int, array{label: string, nombre: int, territoires: list<Territoire>}>,
     *     constructions: array<int, array{label: string, nombre: int, territoires: list<Territoire>}>
     * }
     */
    public function bilan(iterable $groupesGn): array
    {
        $masseMonetaire = 0;
        $ressources = [];
        $ingredients = [];
        $constructions = [];

        foreach ($groupesGn as $groupeGn) {
            $groupe = $groupeGn->getGroupe();
            $masseMonetaire += (int) $groupe->getRichesse();

            // Stocks du groupe
            foreach ($groupe->getGroupeHasRessources() as $groupeHasRessource) {
                $ressource = $groupeHasRessource->getRessource();
                self::cumuler($ressources, (int) $ressource->getId(), (string) $ressource->getLabel(), (int) $groupeHasRessource->getQuantite());
            }

            foreach ($groupe->getGroupeHasIngredients() as $groupeHasIngredient) {
                $ingredient = $groupeHasIngredient->getIngredient();
                self::cumuler($ingredients, (int) $ingredient?->getId(), (string) $ingredient?->getLabel(), (int) $groupeHasIngredient->getQuantite());
            }

            // Apports des territoires contrôlés
            foreach ($groupe->getTerritoires() as $territoire) {
                $masseMonetaire += (int) $territoire->getTresor();
                self::cumulerTerritoire($territoire, $ressources, $ingredients, $constructions);
            }
        }

        return [
            'masseMonetaire' => $masseMonetaire,
            'ressources' => self::trier($ressources),
            'ingredients' => self::trier($ingredients),
            'constructions' => self::trier($constructions),
        ];
    }

    /**
     * @param array<int, array{label: string, nombre: int, territoires: list<Territoire>}> $ressources
     * @param array<int, array{label: string, nombre: int, territoires: list<Territoire>}> $ingredients
     * @param array<int, array{label: string, nombre: int, territoires: list<Territoire>}> $constructions
     */
    private static function cumulerTerritoire(Territoire $territoire, array &$ressources, array &$ingredients, array &$constructions): void
    {
        foreach ($territoire->getExportations() as $ressource) {
            self::cumuler($ressources, (int) $ressource->getId(), (string) $ressource->getLabel(), 1, $territoire);
        }

        foreach ($territoire->getIngredients() as $ingredient) {
            self::cumuler($ingredients, (int) $ingredient->getId(), (string) $ingredient->getLabel(), 1, $territoire);
        }

        foreach ($territoire->getConstructions() as $construction) {
            self::cumuler($constructions, (int) $construction->getId(), (string) $construction->getLabel(), 1, $territoire);
        }
    }

    /**
     * @param array<int, array{label: string, nombre: int, territoires: list<Territoire>}> $tableau
     */
    private static function cumuler(array &$tableau, int $id, string $label, int $nombre, ?Territoire $territoire = null): void
    {
        $tableau[$id] ??= ['label' => $label, 'nombre' => 0, 'territoires' => []];
        $tableau[$id]['nombre'] += $nombre;
        if ($territoire instanceof Territoire) {
            $tableau[$id]['territoires'][] = $territoire;
        }
    }

    /**
     * @param array<int, array{label: string, nombre: int, territoires: list<Territoire>}> $tableau
     *
     * @return array<int, array{label: string, nombre: int, territoires: list<Territoire>}>
     */
    private static function trier(array $tableau): array
    {
        uasort($tableau, static fn (array $a, array $b): int => $b['nombre'] <=> $a['nombre']);

        return $tableau;
    }
}
