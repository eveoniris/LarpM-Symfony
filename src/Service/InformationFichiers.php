<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;

/** Lit la liste des comptes et les textes de app:information:envoyer. */
final class InformationFichiers
{
    /** @return array<int, array{ordre: int, variante: string}> */
    public function lireListe(string $chemin): array
    {
        $lignes = is_file($chemin) ? file($chemin, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) : false;
        if (false === $lignes || [] === $lignes) {
            throw new RuntimeException('Liste introuvable ou vide : ' . $chemin);
        }

        $liste = [];
        foreach ($lignes as $numero => $ligne) {
            if (1 !== preg_match('/^\s*(\d+)\s*;\s*(\d+)\s*;\s*([A-Za-z0-9_-]+)\s*$/', $ligne, $m)) {
                throw new RuntimeException(\sprintf('Liste : ligne %d invalide.', $numero + 1));
            }

            $liste[(int) $m[1]] = ['ordre' => (int) $m[2], 'variante' => $m[3]];
        }

        return $liste;
    }

    /**
     * @param array<int, array{ordre: int, variante: string}> $liste
     *
     * @return array<string, array{sujet: string, message: string}>
     */
    public function lireTextes(string $dossier, array $liste): array
    {
        $textes = [];
        foreach (array_unique(array_column($liste, 'variante')) as $variante) {
            $chemin = rtrim($dossier, '/\\') . '/' . $variante . '.md';
            $contenu = is_file($chemin) ? trim((string) file_get_contents($chemin)) : '';
            [$sujet, $message] = array_map(trim(...), explode("\n", $contenu, 2) + [1 => '']);

            if ('' === $sujet || '' === $message || mb_strlen($sujet) > 255) {
                throw new RuntimeException('Texte absent ou incomplet (sujet puis message) : ' . $chemin);
            }

            // Un [passage à compléter] oublié ne doit jamais partir. Les liens markdown [texte](url) restent permis.
            if (1 === preg_match('/\[[^\]\n]*\](?!\()/', $contenu)) {
                throw new RuntimeException('Passage entre crochets à compléter dans : ' . $chemin);
            }

            $textes[$variante] = ['sujet' => $sujet, 'message' => $message];
        }

        return $textes;
    }
}
