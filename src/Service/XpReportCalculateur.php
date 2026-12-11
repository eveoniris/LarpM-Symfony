<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Personnage;

/**
 * Calcul du bonus d'XP transmis à la mort d'un personnage (règles XP-05 et XP-06).
 *
 * Base = XP acquis en jeu par le défunt : on retire les gains de création, le bonus lié à l'âge,
 * la naissance de l'héritier et les bonus déjà reçus d'un autre défunt.
 * Bonus = tiers de la base arrondi au supérieur, ou moitié si le bénéficiaire est l'héritier.
 */
final class XpReportCalculateur
{
    public const string MODE_TIERS = 'tiers';
    public const string MODE_MOITIE = 'moitie';

    public const string LIBELLE_CREATION = 'Création de votre personnage';
    public const string LIBELLE_BONUS_AGE = "Bonus lié à l'age";
    public const string LIBELLE_NAISSANCE_HERITIER = "Naissance de l'héritier";
    public const string LIBELLE_SUPPRESSION_COMPETENCE = 'Suppression de la compétence';

    /** Préfixe du gain créé par le report (suivi du nom du défunt). */
    public const string PREFIXE_REPORT = "Bonus d'XP de la mort de ";

    /** XP acquis en jeu par le défunt, sans les gains qui ne comptent pas (plancher à 0). */
    public function base(Personnage $personnage): int
    {
        $base = 0;
        foreach ($this->detail($personnage) as $ligne) {
            if (!$ligne['compte']) {
                continue;
            }
            $base += $ligne['xp'];
        }

        return max(0, $base);
    }

    /**
     * Chaque gain du défunt, dans l'ordre, avec la raison pour laquelle il ne compte pas (null s'il compte).
     * C'est la source unique du calcul et de son affichage détaillé.
     *
     * @return list<array{libelle: string, date: ?\DateTimeInterface, xp: int, compte: bool, raison: ?string}>
     */
    public function detail(Personnage $personnage): array
    {
        $lignes = [];
        foreach ($personnage->getExperienceGains() as $gain) {
            $libelle = trim((string) $gain->getExplanation());
            $raison = $this->raisonExclusion($libelle);
            $lignes[] = [
                'libelle' => $libelle,
                'date' => $gain->getOperationDate(),
                'xp' => $gain->getXpGain(),
                'compte' => null === $raison,
                'raison' => $raison,
            ];
        }
        usort($lignes, static fn (array $a, array $b): int => ($a['date']?->getTimestamp() ?? 0) <=> ($b['date']?->getTimestamp() ?? 0));

        return $lignes;
    }

    public function montant(int $base, string $mode): int
    {
        $base = max(0, $base);

        return match ($mode) {
            self::MODE_TIERS => intdiv(num1: $base + 2, num2: 3),
            self::MODE_MOITIE => intdiv(num1: $base + 1, num2: 2),
            default => throw new \InvalidArgumentException(\sprintf('Mode de report inconnu : %s', $mode)),
        };
    }

    /**
     * @return array{base: int, tiers: int, moitie: int}
     */
    public function montants(Personnage $defunt): array
    {
        $base = $this->base($defunt);

        return [
            'base' => $base,
            self::MODE_TIERS => $this->montant($base, self::MODE_TIERS),
            self::MODE_MOITIE => $this->montant($base, self::MODE_MOITIE),
        ];
    }

    /**
     * Raison pour laquelle un gain ne compte pas dans la base, ou null s'il compte. La comparaison ignore casse,
     * accents et forme de l'apostrophe : les historiques saisis à la main ou repris de l'ancienne application n'ont
     * pas toujours le libellé exact (« Bonus lié à l'âge », « Modification liée à l'age »...).
     */
    private function raisonExclusion(string $libelle): ?string
    {
        $normalise = $this->normaliser($libelle);

        return match (true) {
            $normalise === $this->normaliser(self::LIBELLE_CREATION) => 'XP de création du personnage',
            1 === preg_match('/^(bonus|modification)\b.{0,20}\bage\b/', $normalise) => 'Bonus lié à l\'âge',
            $normalise === $this->normaliser(self::LIBELLE_NAISSANCE_HERITIER) => 'Naissance de l\'héritier',
            str_contains($normalise, $this->normaliser(self::LIBELLE_SUPPRESSION_COMPETENCE)) || str_contains($normalise, 'rembours') => 'Remboursement (retrait de compétence)',
            str_starts_with($normalise, $this->normaliser(self::PREFIXE_REPORT)) => 'Bonus déjà reçu d\'un autre défunt',
            default => null,
        };
    }

    private function normaliser(string $libelle): string
    {
        $texte = html_entity_decode($libelle, \ENT_QUOTES | \ENT_HTML5, encoding: 'UTF-8');
        $texte = strtr(mb_strtolower($texte, encoding: 'UTF-8'), [
            'à' => 'a',
            'â' => 'a',
            'é' => 'e',
            'è' => 'e',
            'ê' => 'e',
            '’' => "'",
            '‘' => "'",
            '´' => "'",
            '`' => "'",
        ]);

        return trim((string) preg_replace('/\s+/', replacement: ' ', subject: $texte));
    }
}
