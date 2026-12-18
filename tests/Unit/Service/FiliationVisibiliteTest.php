<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Personnage;
use App\Entity\PersonnageLignee;
use App\Enum\FiliationVisibilite;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Règle de visibilité d'un lien de filiation (décision du 2026-12-16) : SECRET = le parent et l'enfant
 * du lien seulement, sans transitivité ; SCENARISTE = caché à tous les joueurs ; staff = tout.
 */
#[Group('unit')]
class FiliationVisibiliteTest extends TestCase
{
    private static function personnage(int $id): Personnage
    {
        return (new Personnage())->setId($id);
    }

    private static function lien(Personnage $enfant, Personnage $parent, FiliationVisibilite $visibilite): PersonnageLignee
    {
        $lien = new PersonnageLignee();
        $lien->setPersonnage($enfant);
        $lien->setParent1($parent);
        $lien->setParent2(null);
        $lien->setParent1Visibilite($visibilite);

        return $lien;
    }

    public function testUnLienPublicEstVisibleDeTous(): void
    {
        $lien = self::lien(self::personnage(2), self::personnage(1), FiliationVisibilite::PUBLIC);

        static::assertTrue($lien->parentVisiblePar(1, self::personnage(99), false));
        static::assertTrue($lien->parentVisiblePar(1, null, false));
    }

    public function testUnLienSecretNEstPasTransitif(): void
    {
        $grandPere = self::personnage(1);
        $pere = self::personnage(2);
        $petitFils = self::personnage(3);
        $grandPereVersPere = self::lien($pere, $grandPere, FiliationVisibilite::SECRET);
        $pereVersPetitFils = self::lien($petitFils, $pere, FiliationVisibilite::SECRET);

        // Le père voit son père et son fils
        static::assertTrue($grandPereVersPere->parentVisiblePar(1, $pere, false));
        static::assertTrue($pereVersPetitFils->parentVisiblePar(1, $pere, false));
        // Le grand-père voit son fils, pas le lien du fils vers le petit-fils
        static::assertTrue($grandPereVersPere->parentVisiblePar(1, $grandPere, false));
        static::assertFalse($pereVersPetitFils->parentVisiblePar(1, $grandPere, false));
        // Le petit-fils voit son père, pas le lien du père vers le grand-père
        static::assertTrue($pereVersPetitFils->parentVisiblePar(1, $petitFils, false));
        static::assertFalse($grandPereVersPere->parentVisiblePar(1, $petitFils, false));
    }

    public function testUnLienScenaristeEstCacheMemeAuParentEtALEnfant(): void
    {
        $parent = self::personnage(1);
        $enfant = self::personnage(2);
        $lien = self::lien($enfant, $parent, FiliationVisibilite::SCENARISTE);

        static::assertFalse($lien->parentVisiblePar(1, $parent, false));
        static::assertFalse($lien->parentVisiblePar(1, $enfant, false));
        static::assertTrue($lien->parentVisiblePar(1, null, true));
    }

    public function testSansParentIlNYAPasDeLien(): void
    {
        $lien = self::lien(self::personnage(2), self::personnage(1), FiliationVisibilite::PUBLIC);

        static::assertFalse($lien->parentVisiblePar(2, self::personnage(2), true));
    }
}
