<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Fleuve;
use App\Entity\Territoire;
use App\Entity\ZoneMaritime;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Lit les emplacements de bateaux saisis en texte libre (« 2 Navires sur la côte de Perle ») et cherche le lieu correspondant.
 *
 * Un lieu n'est retenu que s'il est seul possible : sinon le navire reste à placer par un scénariste.
 */
class NavireLocalisationTexte
{
    /** Mots sans valeur pour reconnaître un lieu. */
    private const string MOTS_VIDES = '/\b(de|du|des|d|la|le|les|l|mer|fleuve|riviere)\b/';

    /**
     * Un fragment de texte par navire, null quand le texte ne dit rien de ce navire.
     *
     * @return list<string|null>
     */
    public function repartir(string $texte, int $nombre): array
    {
        $texte = strip_tags(str_replace(['<br>', '<br/>', '<br />'], replace: "\n", subject: $texte));
        $fragments = array_values(array_filter(
            array_map(static fn (string $fragment): string => trim($fragment), preg_split('/\R|;|,| - | et (?=\d)/u', $texte) ?: []),
            static fn (string $fragment): bool => '' !== $fragment,
        ));

        $navires = [];
        foreach ($fragments as $fragment) {
            $quantite = 1 === preg_match('/^(\d+)\b/', $fragment, $trouve) ? (int) $trouve[1] : (1 === \count($fragments) ? $nombre : 1);
            array_push($navires, ...array_fill(0, min($quantite, $nombre), $fragment));
        }

        return \array_slice(array_pad($navires, $nombre, null), offset: 0, length: $nombre);
    }

    /**
     * @param list<ZoneMaritime> $zones
     */
    public function trouverZone(string $texte, array $zones): ?ZoneMaritime
    {
        // « Kambuja » est aussi un territoire : une « Mer de... » doit être citée comme telle
        $enMer = 1 === preg_match('/\bmer\b/', $this->normaliser($texte));

        return $this->trouver($texte, array_filter($zones, fn (ZoneMaritime $zone): bool => $enMer || !str_starts_with($this->normaliser($zone->getNom()), 'mer ')));
    }

    /**
     * @param list<Fleuve> $fleuves
     */
    public function trouverFleuve(string $texte, array $fleuves): ?Fleuve
    {
        return $this->parleDeFleuve($texte) ? $this->trouver($texte, $fleuves) : null;
    }

    /**
     * @param list<Territoire> $territoires
     */
    public function trouverTerritoire(string $texte, array $territoires): ?Territoire
    {
        return $this->trouver($texte, $territoires);
    }

    public function parleDeFleuve(string $texte): bool
    {
        return 1 === preg_match('/\b(fleuve|riviere)\b/', $this->normaliser($texte));
    }

    /**
     * Seul lieu dont le nom figure dans le texte. Entre deux noms emboîtés, le plus long l'emporte.
     *
     * @template T of Fleuve|Territoire|ZoneMaritime
     *
     * @param array<array-key, T> $lieux
     *
     * @return T|null
     */
    private function trouver(string $texte, array $lieux): Fleuve|Territoire|ZoneMaritime|null
    {
        $texte = ' ' . $this->retirerMotsVides($texte) . ' ';
        $trouves = [];
        foreach ($lieux as $lieu) {
            $nom = $this->retirerMotsVides((string) $lieu->getNom());
            if (mb_strlen($nom) >= 3 && str_contains($texte, ' ' . $nom . ' ')) {
                $trouves[] = [$nom, $lieu];
            }
        }
        $trouves = array_values(array_filter(
            $trouves,
            static fn (array $candidat): bool => !array_any($trouves, static fn (array $autre): bool => $autre[0] !== $candidat[0] && str_contains($autre[0], $candidat[0])),
        ));

        return 1 === \count($trouves) ? $trouves[0][1] : null;
    }

    private function retirerMotsVides(string $texte): string
    {
        return trim((string) preg_replace('/ +/', ' ', (string) preg_replace(self::MOTS_VIDES, ' ', $this->normaliser($texte))));
    }

    /** Minuscules sans accent, au singulier. La mer s'écrit « Vilayet » ou « Villayet » selon les saisies. */
    private function normaliser(string $texte): string
    {
        $texte = (new AsciiSlugger('fr'))
            ->slug($texte, ' ')
            ->lower()
            ->toString();

        return (string) preg_replace('/(?<=\w\w\w)s\b/', '', str_replace('villayet', replace: 'vilayet', subject: $texte));
    }
}
