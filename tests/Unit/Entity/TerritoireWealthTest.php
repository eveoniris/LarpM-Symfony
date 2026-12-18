<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Construction;
use App\Entity\Territoire;
use App\Enum\TerritoireStatut;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
class TerritoireWealthTest extends TestCase
{
    private function makeTerritoire(int $tresor, TerritoireStatut $statut = TerritoireStatut::STABLE): Territoire
    {
        $t = new Territoire();
        $t->setTresor($tresor);
        $t->setStatut($statut);

        return $t;
    }

    private function makeConstruction(int $revenu = 0, int $defense = 0): Construction
    {
        $c = $this->createStub(Construction::class);
        $c->method('getRevenu')->willReturn($revenu);
        $c->method('getDefense')->willReturn($defense);
        $c->method('addTerritoire')->willReturnSelf();

        return $c;
    }

    // ── getRichesse() ──────────────────────────────────────────────────────────

    #[Group('TERR-01')]
    public function testRichesseStableTerritoireReturnsTresor(): void
    {
        $t = $this->makeTerritoire(100, TerritoireStatut::STABLE);

        static::assertSame(100, $t->getRichesse());
    }

    #[Group('TERR-01')]
    public function testRichesseUnstableTerritoireIsHalved(): void
    {
        $t = $this->makeTerritoire(100, TerritoireStatut::INSTABLE);

        static::assertSame(50.0, $t->getRichesse());
    }

    #[Group('TERR-01')]
    public function testRichesseUnstableWithOddTresorCeilsUp(): void
    {
        $t = $this->makeTerritoire(101, TerritoireStatut::INSTABLE);

        // ceil(101 / 2) = 51
        static::assertSame(51.0, $t->getRichesse());
    }

    #[Group('TERR-01')]
    public function testRichesseUnstableWithConstructionRevenueBeforeHalving(): void
    {
        $t = $this->makeTerritoire(100, TerritoireStatut::INSTABLE);
        // Comptoir commercial : +10 de revenu
        $t->addConstruction($this->makeConstruction(10));

        // (100 + 10) / 2 = 55
        static::assertSame(55.0, $t->getRichesse());
    }

    #[Group('TERR-01')]
    public function testRichesseStableAddsConstructionRevenue(): void
    {
        $t = $this->makeTerritoire(100, TerritoireStatut::STABLE);
        $t->addConstruction($this->makeConstruction(10));
        $t->addConstruction($this->makeConstruction(5));

        // Stable : trésor + revenus, sans division
        static::assertSame(115, $t->getRichesse());
    }

    #[Group('TERR-01')]
    public function testRichesseStableWithoutConstructionReturnsTresor(): void
    {
        $t = $this->makeTerritoire(40, TerritoireStatut::STABLE);

        static::assertSame(40, $t->getRichesse());
    }

    #[Group('TERR-01')]
    public function testRichesseNullTresorCountsAsZero(): void
    {
        $t = new Territoire();
        $t->setStatut(TerritoireStatut::STABLE);
        $t->addConstruction($this->makeConstruction(7));

        static::assertSame(7, $t->getRichesse());
        static::assertSame(0, (new Territoire())->getRichesse());
    }

    #[Group('TERR-01')]
    public function testRichesseUnstableNullTresorHalvesRevenueOnly(): void
    {
        $t = new Territoire();
        $t->setStatut(TerritoireStatut::INSTABLE);
        $t->addConstruction($this->makeConstruction(7));

        // ceil(7 / 2) = 4
        static::assertSame(4.0, $t->getRichesse());
    }

    #[Group('TERR-01')]
    public function testRichesseUnstableAccumulatesMultipleConstructions(): void
    {
        $t = $this->makeTerritoire(50, TerritoireStatut::INSTABLE);
        $t->addConstruction($this->makeConstruction(10)); // Comptoir +10
        $t->addConstruction($this->makeConstruction(10)); // Foyer d'orfèvre +10
        $t->addConstruction($this->makeConstruction(5)); // Port +5

        // (50 + 10 + 10 + 5) / 2 = 37.5 → ceil = 38
        static::assertSame(38.0, $t->getRichesse());
    }

    // ── getDefense() ──────────────────────────────────────────────────────────

    #[Group('TERR-02')]
    public function testDefenseZeroWhenNoResistanceAndNoConstructions(): void
    {
        $t = $this->makeTerritoire(0);
        $t->setResistance(0);

        static::assertSame(0, $t->getDefense());
    }

    #[Group('TERR-02')]
    public function testDefenseIncludesResistance(): void
    {
        $t = $this->makeTerritoire(0);
        $t->setResistance(15);

        static::assertSame(15, $t->getDefense());
    }

    #[Group('TERR-02')]
    public function testDefenseIncludesConstructionDefense(): void
    {
        $t = $this->makeTerritoire(0);
        $t->setResistance(10);
        $t->addConstruction($this->makeConstruction(0, 5));
        $t->addConstruction($this->makeConstruction(0, 3));

        static::assertSame(18, $t->getDefense());
    }

    #[Group('TERR-02')]
    public function testDefenseZeroResistanceNotAddedWhenItIsZero(): void
    {
        $t = $this->makeTerritoire(0);
        $t->setResistance(0);
        $t->addConstruction($this->makeConstruction(0, 7));

        // 0 resistance is explicitly excluded (0 !== 0 is false → skipped)
        static::assertSame(7, $t->getDefense());
    }

    // ── isStable() ────────────────────────────────────────────────────────────

    #[Group('TERR-03')]
    public function testIsStableReturnsTrueForStableStatut(): void
    {
        $t = $this->makeTerritoire(0, TerritoireStatut::STABLE);

        static::assertTrue($t->isStable());
    }

    #[Group('TERR-03')]
    public function testIsStableReturnsFalseForInstableStatut(): void
    {
        $t = $this->makeTerritoire(0, TerritoireStatut::INSTABLE);

        static::assertFalse($t->isStable());
    }

    #[Group('TERR-03')]
    public function testIsStableTrueByDefaultWhenStatutIsNull(): void
    {
        // BaseTerritoire::getStatut() returns STABLE when $this->statut is falsy
        $t = new Territoire();
        $t->setTresor(0);
        // No setStatut() call

        static::assertTrue($t->isStable());
    }
}
