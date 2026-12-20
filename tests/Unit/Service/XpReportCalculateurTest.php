<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\ExperienceGain;
use App\Entity\Personnage;
use App\Service\XpReportCalculateur;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('rulebook')]
#[Group('XP-06')]
#[Group('XP-05')]
#[Group('unit')]
final class XpReportCalculateurTest extends TestCase
{
    /**
     * @param array<int, array{0: string, 1: int}> $gains
     */
    private function personnage(array $gains): Personnage
    {
        $personnage = new Personnage();
        foreach ($gains as [$libelle, $xp]) {
            $personnage->addExperienceGain(
                (new ExperienceGain())
                    ->setExplanation($libelle)
                    ->setXpGain($xp)
                    ->setOperationDate(new \DateTime())
                    ->setPersonnage($personnage),
            );
        }

        return $personnage;
    }

    public function testExempleDuLivreCree17Mort25DonneTrois(): void
    {
        $calculateur = new XpReportCalculateur();
        $defunt = $this->personnage([
            [XpReportCalculateur::LIBELLE_CREATION, 17],
            ['Participation au GN 1',               8],
        ]);

        static::assertSame(8, $calculateur->base($defunt));
        static::assertSame(3, $calculateur->montant(8, XpReportCalculateur::MODE_TIERS));
        static::assertSame(4, $calculateur->montant(8, XpReportCalculateur::MODE_MOITIE));
    }

    public function testLaBaseExclutCreationAgeNaissanceSuppressionEtReports(): void
    {
        $calculateur = new XpReportCalculateur();
        $defunt = $this->personnage([
            [XpReportCalculateur::LIBELLE_CREATION, 17],
            [XpReportCalculateur::LIBELLE_BONUS_AGE, 2],
            [XpReportCalculateur::LIBELLE_NAISSANCE_HERITIER, 10],
            [XpReportCalculateur::PREFIXE_REPORT . 'Conan', 5],
            ['Suppression de la compétence Combat', -3],
            ['Participation', 2],
            ['XP post mortem', 4],
            ['Inter-jeu', 3],
        ]);

        static::assertSame(9, $calculateur->base($defunt));
        static::assertSame(['base' => 9, 'tiers' => 3, 'moitie' => 5], $calculateur->montants($defunt));
    }

    /** Cas signalé : seuls les 2 + 2 XP de jeu comptent, soit 2 XP au tiers (et non 4 avec le bonus d'âge). */
    public function testSeulsLesGainsDeJeuComptent(): void
    {
        $defunt = $this->personnage([
            [XpReportCalculateur::LIBELLE_CREATION, 11],
            ["Bonus lié à l'âge",                   7],
            ['Remboursement compétence retirée',    1],
            ['Participation',                       2],
            ['Beau jeu',                            2],
        ]);

        static::assertSame(['base' => 4, 'tiers' => 2, 'moitie' => 2], (new XpReportCalculateur())->montants($defunt));
    }

    /** @return iterable<string, array{string}> */
    public static function libellesExclus(): iterable
    {
        yield 'âge, libellé de l\'application' => [XpReportCalculateur::LIBELLE_BONUS_AGE];
        yield 'âge avec accent et apostrophe typographique' => ['Bonus lié à l’Âge'];
        yield 'âge en entité HTML' => ['Bonus lié à l&#039;age'];
        yield 'âge saisi court' => ["Bonus d'age"];
        yield 'ancien libellé de vieillissement' => ["Modification liée à l'age"];
        yield 'création sans accent' => ['creation de votre personnage'];
        yield 'remboursement manuel' => ['+1 Remboursé suite à retrait de compétence'];
        yield 'retrait automatique' => ['Suppression de la compétence Combat'];
    }

    #[DataProvider('libellesExclus')]
    public function testLibellesExclusDeLaBase(string $libelle): void
    {
        static::assertSame(0, (new XpReportCalculateur())->base($this->personnage([[$libelle, 5]])));
    }

    public function testUnGainDeJeuNEstPasPrisPourUnBonusDAge(): void
    {
        $defunt = $this->personnage([['Bonus courage', 1], ['Bonus voyage', 1], ['Beau jeu', 1]]);

        static::assertSame(3, (new XpReportCalculateur())->base($defunt));
    }

    public function testLeDetailDonneLaRaisonDeChaqueGainEcarte(): void
    {
        $detail = (new XpReportCalculateur())->detail($this->personnage([
            [XpReportCalculateur::LIBELLE_CREATION,           11],
            ["Modification liée à l'age",                     7],
            ['Suppression de la compétence Forge - Apprenti', 1],
            ['Participation',                                 2],
        ]));

        static::assertSame([false, false, false, true], array_column($detail, 'compte'));
        static::assertSame(['XP de création du personnage', 'Bonus lié à l\'âge', 'Remboursement (retrait de compétence)', null], array_column($detail, 'raison'));
    }

    public function testBaseNegativeRamenee(): void
    {
        $calculateur = new XpReportCalculateur();
        $defunt = $this->personnage([['Sanction', -4]]);

        static::assertSame(0, $calculateur->base($defunt));
        static::assertSame(0, $calculateur->montant(0, XpReportCalculateur::MODE_TIERS));
    }

    /** @return iterable<string, array{int, int, int}> */
    public static function arrondis(): iterable
    {
        yield 'zéro' => [0, 0, 0];
        yield 'un' => [1, 1, 1];
        yield 'deux' => [2, 1, 1];
        yield 'trois' => [3, 1, 2];
        yield 'quatre' => [4, 2, 2];
        yield 'six' => [6, 2, 3];
        yield 'sept' => [7, 3, 4];
        yield 'huit' => [8, 3, 4];
    }

    #[DataProvider('arrondis')]
    public function testArrondiAuSuperieur(int $base, int $tiers, int $moitie): void
    {
        $calculateur = new XpReportCalculateur();

        static::assertSame($tiers, $calculateur->montant($base, XpReportCalculateur::MODE_TIERS));
        static::assertSame($moitie, $calculateur->montant($base, XpReportCalculateur::MODE_MOITIE));
    }

    public function testModeInconnuRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new XpReportCalculateur())->montant(5, 'quart');
    }
}
