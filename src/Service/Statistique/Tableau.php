<?php

declare(strict_types=1);

namespace App\Service\Statistique;

/**
 * Liste de statistiques : la même structure alimente l'affichage, les barres et l'export CSV.
 */
final readonly class Tableau
{
    /**
     * @param list<string>                 $entetes
     * @param list<list<int|float|string>> $lignes
     * @param bool                         $ordonne les barres gardent l'ordre des lignes (semaines, étapes)
     */
    public function __construct(
        public string $titre,
        public array $entetes,
        public array $lignes,
        public bool $ordonne = false,
    ) {
    }

    /**
     * Une colonne par GN, les lignes alignées par libellé (0 si le libellé est absent d'un GN).
     *
     * @param list<string>                                  $colonnes libellés des GN
     * @param list<list<array{label: string, value: int}>> $series   une série par colonne, même ordre
     */
    public static function comparaison(string $titre, string $premiereColonne, array $colonnes, array $series): self
    {
        $valeurs = [];
        foreach ($series as $index => $serie) {
            foreach ($serie as ['label' => $label, 'value' => $value]) {
                $valeurs[$label] ??= array_fill(0, \count($colonnes), 0);
                $valeurs[$label][$index] += $value;
            }
        }

        $lignes = [];
        foreach ($valeurs as $label => $ligne) {
            $lignes[] = [(string) $label, ...$ligne];
        }

        return new self($titre, [$premiereColonne, ...$colonnes], $lignes);
    }

    /**
     * Données des barres horizontales : les plus grands totaux tous GN confondus, puis « Autres ».
     *
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int|float|string>}>}
     */
    public function barres(int $limite = 10): array
    {
        $lignes = $this->lignes;

        $reste = [];
        // Des lignes ordonnées restent toutes affichées : une semaine à zéro fait partie du rythme.
        if (!$this->ordonne) {
            $lignes = array_values(array_filter($lignes, static fn (array $ligne): bool => [] !== array_filter(\array_slice($ligne, 1))));
            $total = static fn (array $ligne): int|float => array_sum(\array_slice($ligne, 1));
            usort($lignes, static fn (array $a, array $b): int => [$total($b), $a[0]] <=> [$total($a), $b[0]]);

            $reste = \array_slice($lignes, $limite);
            $lignes = \array_slice($lignes, 0, $limite);
        }

        if ([] !== $reste) {
            $autres = ['Autres'];
            for ($colonne = 1; $colonne < \count($this->entetes); ++$colonne) {
                $autres[] = array_sum(array_column($reste, $colonne));
            }
            $lignes[] = $autres;
        }

        $datasets = [];
        for ($colonne = 1; $colonne < \count($this->entetes); ++$colonne) {
            $datasets[] = ['label' => $this->entetes[$colonne], 'data' => array_column($lignes, $colonne)];
        }

        return ['labels' => array_map(strval(...), array_column($lignes, 0)), 'datasets' => $datasets];
    }

    /**
     * En-têtes du CSV : les libellés de GN sont saisis librement, donc protégés eux aussi.
     *
     * @return list<string>
     */
    public function entetesCsv(): array
    {
        return array_map(static fn (string $entete): string => (string) self::cellule($entete), $this->entetes);
    }

    /**
     * Lignes complètes pour le CSV, protégées contre l'interprétation en formule par un tableur.
     *
     * @return list<list<int|float|string>>
     */
    public function lignesCsv(): array
    {
        return array_map(static fn (array $ligne): array => array_map(self::cellule(...), $ligne), $this->lignes);
    }

    private static function cellule(int|float|string $cellule): int|float|string
    {
        return \is_string($cellule) && 1 === preg_match('/^[=+\-@\t\r]/', $cellule) ? "'" . $cellule : $cellule;
    }
}
