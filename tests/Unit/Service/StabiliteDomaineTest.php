<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Enum\TerritoireStatut;
use App\Service\StabiliteDomaine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[Group('TERR-04')]
class StabiliteDomaineTest extends TestCase
{
    /** @return iterable<string, array{int, int}> */
    public static function grille(): iterable
    {
        yield '1 fief' => [1, 5];
        yield '2 fiefs' => [2, 8];
        yield '3 fiefs' => [3, 11];
        yield '4 fiefs' => [4, 15];
        yield '5 fiefs' => [5, 20];
        yield '9 fiefs' => [9, 20];
    }

    #[DataProvider('grille')]
    public function testRenommeRequiseSansPalais(int $nbFiefs, int $attendu): void
    {
        static::assertSame($attendu, (new StabiliteDomaine())->renommeRequise($nbFiefs, false));
    }

    #[DataProvider('grille')]
    public function testPalaisReduitDeCinqPoints(int $nbFiefs, int $attendu): void
    {
        static::assertSame($attendu - 5, (new StabiliteDomaine())->renommeRequise($nbFiefs, true));
    }

    public function testRenommeRequiseJamaisNegative(): void
    {
        static::assertSame(0, (new StabiliteDomaine())->renommeRequise(0, true));
        static::assertSame(0, (new StabiliteDomaine())->renommeRequise(1, true));
    }

    public function testSeuilExactSansPalais(): void
    {
        $s = new StabiliteDomaine();

        static::assertSame(TerritoireStatut::INSTABLE, $s->statut(7, 2, false));
        static::assertSame(TerritoireStatut::STABLE, $s->statut(8, 2, false));
        static::assertSame(TerritoireStatut::STABLE, $s->statut(9, 2, false));
    }

    public function testSeuilExactAvecPalais(): void
    {
        $s = new StabiliteDomaine();

        static::assertSame(TerritoireStatut::INSTABLE, $s->statut(2, 2, true));
        static::assertSame(TerritoireStatut::STABLE, $s->statut(3, 2, true));
    }

    public function testPalaisFaitPasserDInstableAStable(): void
    {
        $s = new StabiliteDomaine();

        static::assertSame(TerritoireStatut::INSTABLE, $s->statut(15, 5, false));
        static::assertSame(TerritoireStatut::STABLE, $s->statut(15, 5, true));
    }

    public function testPalaisNonCumulatif(): void
    {
        // Le calcul ne prend qu'un booléen : plusieurs Palais ne retirent jamais plus de 5 points.
        $s = new StabiliteDomaine();

        static::assertSame(15, $s->renommeRequise(5, true));
        static::assertSame(TerritoireStatut::INSTABLE, $s->statut(14, 5, true));
    }
}
