<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockObjet;
use App\Entity\StockRangement;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Format des fichiers CSV du stock, commun à l'export et à l'import : colonnes, lecture d'un fichier et écriture
 * normalisée de chaque valeur (deux valeurs égales s'écrivent toujours de la même façon).
 */
final class StockCsvFormat
{
    /** Type de fichier => colonnes (clé => titre), dans l'ordre où les fichiers doivent être importés. */
    public const array COLONNES = [
        'localisations' => [
            'code' => 'Code',
            'nom' => 'Nom',
            'description' => 'Description',
            'actif' => 'Actif',
        ],
        'rangements' => [
            'localisation' => 'Localisation',
            'code' => 'Code',
            'type' => 'Type',
            'couleur' => 'Couleur',
            'commentaire' => 'Commentaire',
            'actif' => 'Actif',
        ],
        'etiquettes' => [
            'famille' => 'Famille',
            'nom' => 'Nom',
            'description' => 'Description',
            'actif' => 'Active',
        ],
        'objets' => [
            'numero' => 'Numéro',
            'nom' => 'Nom',
            'nature' => 'Nature',
            'description' => 'Description',
            'localisation' => 'Localisation',
            'rangement' => 'Rangement',
            'sousRangement' => 'Sous-rangement',
            'etat' => 'État',
            'statut' => 'Statut',
            'commentaire' => 'Commentaire',
            'proprietaire' => 'Propriétaire',
            'nombre' => 'Quantité',
            'unite' => 'Unité',
            'empruntable' => 'Empruntable',
            'tags' => 'Étiquettes',
            'lastStock' => 'Dernier inventaire',
            'largeur' => 'Largeur (cm)',
            'longueur' => 'Longueur (cm)',
            'hauteur' => 'Hauteur (cm)',
            'masse' => 'Masse (kg)',
            'couleur' => 'Couleur',
            'dateAchat' => 'Date d’achat',
            'typeAchat' => 'Type d’achat',
            'dureeGarantie' => 'Garantie (mois)',
            'prixAchat' => 'Prix d’achat (€)',
            'responsableAchat' => 'Responsable de l’achat',
        ],
    ];

    /** Colonnes qui identifient une ligne : toujours obligatoires (seule la famille d'une étiquette peut être vide). */
    public const array CLES = [
        'localisations' => ['code'],
        'rangements' => ['localisation', 'code'],
        'etiquettes' => ['famille', 'nom'],
        'objets' => ['numero'],
    ];

    public const string SEPARATEUR_TAGS = ' | ';

    public const int MAX_LIGNES = 5000;

    /** Nombre de caractères acceptés par la base. */
    private const array LONGUEURS = ['numero' => 45, 'nom' => 100, 'sousRangement' => 100, 'proprietaire' => 100];

    /** Nombres décimaux : [décimales, valeur maximale]. */
    private const array DECIMAUX = [
        'largeur' => [1, 9_999_999],
        'longueur' => [1, 9_999_999],
        'hauteur' => [1, 9_999_999],
        'masse' => [3, 999_999],
        'prixAchat' => [2, 99_999_999],
    ];

    private const array CHOIX = [
        'nature' => StockObjet::NATURES_AUTORISEES,
        'etat' => StockObjet::ETATS_AUTORISES,
        'statut' => ['En stock', 'Hors stock'],
        'unite' => StockObjet::UNITES_AUTORISEES,
        'couleur' => StockObjet::COULEURS,
        'typeAchat' => StockObjet::TYPES_ACHAT,
        'type' => StockRangement::TYPES,
    ];

    /**
     * Lit un fichier venant d'Excel ou de LibreOffice : séparateur point-virgule, virgule ou tabulation, texte en UTF-8 ou Windows.
     *
     * @return array{type: string, lignes: array<int, array<string, string>>, ignorees: list<string>} lignes : numéro de ligne dans le tableur => valeurs
     */
    public static function lire(string $contenu): array
    {
        $contenu = str_starts_with($contenu, "\xEF\xBB\xBF") ? substr($contenu, 3) : $contenu;
        if (str_contains($contenu, "\0")) {
            throw new \InvalidArgumentException('Ce n’est pas un fichier CSV. Dans Excel : Enregistrer sous, puis « CSV UTF-8 (délimité par des points-virgules) ».');
        }
        if (!mb_check_encoding($contenu, 'UTF-8')) {
            $contenu = (string) mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
        }

        $titres = strtok($contenu, "\r\n");
        if (false === $titres) {
            throw new \InvalidArgumentException('Le fichier est vide.');
        }
        $nombres = [';' => substr_count($titres, ';'), ',' => substr_count($titres, ','), "\t" => substr_count($titres, "\t")];
        arsort($nombres);
        $tableau = self::decouper($contenu, (string) array_key_first($nombres));

        [$type, $cles, $ignorees] = self::reconnaitre(array_shift($tableau) ?? []);
        $lignes = [];
        foreach ($tableau as $i => $cellules) {
            if ('' === trim(implode('', $cellules))) {
                continue;
            }
            $ligne = [];
            foreach ($cles as $position => $cle) {
                $ligne[$cle] = self::texte($cellules[$position] ?? '');
            }
            $lignes[$i + 2] = $ligne;
        }

        if (\count($lignes) > self::MAX_LIGNES) {
            throw new \InvalidArgumentException(sprintf('Le fichier contient %d lignes : le maximum est %d. Coupez-le en plusieurs fichiers.', \count($lignes), self::MAX_LIGNES));
        }

        return ['type' => $type, 'lignes' => $lignes, 'ignorees' => $ignorees];
    }

    /**
     * Écriture normalisée d'une valeur saisie dans un fichier. Une cellule vide reste vide.
     */
    public static function normaliser(string $cle, string $valeur): string
    {
        $valeur = self::texte($valeur);
        if ('' === $valeur) {
            return '';
        }

        if (isset(self::LONGUEURS[$cle]) && mb_strlen($valeur) > self::LONGUEURS[$cle]) {
            throw new \InvalidArgumentException(sprintf('%s : %d caractères maximum.', self::titre($cle), self::LONGUEURS[$cle]));
        }

        return match (true) {
            isset(self::CHOIX[$cle]) => self::choisir($cle, $valeur),
            isset(self::DECIMAUX[$cle]) => self::decimal($cle, $valeur),
            \in_array($cle, ['actif', 'empruntable'], true) => self::ouiNon($cle, $valeur),
            \in_array($cle, ['lastStock', 'dateAchat'], true) => self::date($cle, $valeur)->format('d/m/Y'),
            \in_array($cle, ['nombre', 'dureeGarantie'], true) => (string) self::entier($cle, $valeur),
            \in_array($cle, ['localisation', 'rangement'], true) => mb_strtoupper($valeur),
            default => $valeur,
        };
    }

    /**
     * Valeur normalisée convertie pour les services du stock.
     */
    public static function valeur(string $cle, string $normalisee): bool|int|string|\DateTimeImmutable|null
    {
        return match (true) {
            '' === $normalisee => \in_array($cle, ['actif', 'empruntable', 'nombre'], true) ? throw new \InvalidArgumentException(self::titre($cle) . ' : cette cellule ne peut pas être vide.') : null,
            isset(self::DECIMAUX[$cle]) => str_replace(',', '.', $normalisee),
            \in_array($cle, ['actif', 'empruntable'], true) => 'oui' === $normalisee,
            \in_array($cle, ['lastStock', 'dateAchat'], true) => self::date($cle, $normalisee),
            \in_array($cle, ['nombre', 'dureeGarantie'], true) => self::entier($cle, $normalisee),
            default => $normalisee,
        };
    }

    /** Titre de colonne d'une clé. */
    public static function titre(string $cle): string
    {
        foreach (self::COLONNES as $colonnes) {
            if (isset($colonnes[$cle])) {
                return $colonnes[$cle];
            }
        }

        return $cle;
    }

    /**
     * @return list<list<string>>
     */
    private static function decouper(string $contenu, string $separateur): array
    {
        $flux = fopen('php://temp', 'w+');
        if (false === $flux) {
            throw new \RuntimeException('Flux temporaire indisponible.');
        }
        fwrite($flux, $contenu);
        rewind($flux);
        $tableau = [];
        while (false !== ($cellules = fgetcsv($flux, separator: $separateur, enclosure: '"', escape: ''))) {
            $tableau[] = array_map(strval(...), $cellules);
        }
        fclose($flux);

        return $tableau;
    }

    /**
     * Le type du fichier se déduit de ses colonnes.
     *
     * @param list<string> $titres
     *
     * @return array{string, array<int, string>, list<string>} type, position => clé, titres ignorés
     */
    private static function reconnaitre(array $titres): array
    {
        $positions = [];
        foreach ($titres as $position => $titre) {
            $repere = self::repere($titre);
            if ('' !== $repere && isset($positions[$repere])) {
                throw new \InvalidArgumentException(sprintf('La colonne « %s » est présente deux fois.', trim($titre)));
            }
            $positions[$repere] = $position;
        }

        $type = match (true) {
            isset($positions['numero']) => 'objets',
            isset($positions['code'], $positions['localisation']) => 'rangements',
            isset($positions['code']) => 'localisations',
            isset($positions['famille'], $positions['nom']) => 'etiquettes',
            default => throw new \InvalidArgumentException('Colonnes non reconnues. La première ligne doit contenir les titres des colonnes, comme dans un fichier exporté depuis cette page.'),
        };

        $cles = [];
        foreach (self::COLONNES[$type] as $cle => $titre) {
            $repere = self::repere($titre);
            if (isset($positions[$repere])) {
                $cles[$positions[$repere]] = $cle;
            }
        }

        $ignorees = [];
        foreach ($titres as $position => $titre) {
            if (!isset($cles[$position]) && '' !== trim($titre)) {
                $ignorees[] = trim($titre);
            }
        }

        return [$type, $cles, $ignorees];
    }

    private static function repere(string $titre): string
    {
        return (new AsciiSlugger('fr'))
            ->slug(trim($titre))
            ->lower()
            ->toString();
    }

    /**
     * Texte sans espaces autour. L'apostrophe ajoutée à l'export devant une valeur qui ressemble à une formule est retirée.
     */
    private static function texte(string $valeur): string
    {
        $valeur = trim(str_replace(["\r\n", "\r"], "\n", $valeur));

        return 1 === preg_match("/^'[=+\\-@]/", $valeur) ? substr($valeur, 1) : $valeur;
    }

    private static function choisir(string $cle, string $valeur): string
    {
        if (\in_array($valeur, self::CHOIX[$cle], true)) {
            return $valeur;
        }
        foreach (self::CHOIX[$cle] as $choix) {
            if (self::repere($choix) === self::repere($valeur)) {
                return $choix;
            }
        }

        throw new \InvalidArgumentException(sprintf('%s : « %s » n’est pas accepté. Valeurs possibles : %s.', self::titre($cle), $valeur, implode(', ', self::CHOIX[$cle])));
    }

    private static function ouiNon(string $cle, string $valeur): string
    {
        return match (mb_strtolower($valeur)) {
            'oui', '1', 'vrai', 'true' => 'oui',
            'non', '0', 'faux', 'false' => 'non',
            default => throw new \InvalidArgumentException(sprintf('%s : écrivez oui ou non.', self::titre($cle))),
        };
    }

    private static function date(string $cle, string $valeur): \DateTimeImmutable
    {
        foreach (['d/m/Y', 'Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $valeur);
            if (false !== $date && $date->format($format) === $valeur && $date->format('Y') >= '1900') {
                return $date;
            }
        }

        throw new \InvalidArgumentException(sprintf('%s : « %s » n’est pas une date valide. Écrivez-la sous la forme 31/12/2026.', self::titre($cle), $valeur));
    }

    private static function entier(string $cle, string $valeur): int
    {
        $valeur = self::sansEspaces($valeur);
        if (!ctype_digit($valeur) || \strlen($valeur) > 9) {
            throw new \InvalidArgumentException(sprintf('%s : indiquez un nombre entier positif ou nul.', self::titre($cle)));
        }

        return (int) $valeur;
    }

    private static function decimal(string $cle, string $valeur): string
    {
        [$decimales, $maximum] = self::DECIMAUX[$cle];
        $nombre = str_replace(',', '.', self::sansEspaces($valeur));
        if (1 !== preg_match('/^\d+(\.\d+)?$/', $nombre) || (float) $nombre > $maximum) {
            throw new \InvalidArgumentException(sprintf('%s : « %s » n’est pas un nombre positif valide.', self::titre($cle), $valeur));
        }
        $nombre = number_format((float) $nombre, $decimales, ',', '');

        return rtrim(rtrim($nombre, '0'), ',');
    }

    private static function sansEspaces(string $valeur): string
    {
        return (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $valeur);
    }
}
