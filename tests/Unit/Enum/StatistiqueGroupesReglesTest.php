<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\EffectifGroupe;
use App\Enum\FideliteGroupe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Règles D10 (fidélité) et D11 (effectifs) de l'issue 272, aux seuils.
 */
#[Group('unit')]
class StatistiqueGroupesReglesTest extends TestCase
{
    #[DataProvider('effectifs')]
    public function testEtatDesEffectifs(int $joueurs, int $places, EffectifGroupe $attendu): void
    {
        static::assertSame($attendu, EffectifGroupe::pour($joueurs, $places));
    }

    /** @return iterable<string, array{int, int, EffectifGroupe}> */
    public static function effectifs(): iterable
    {
        yield 'places non renseignées, sous 10' => [6, 0, EffectifGroupe::SOUS_EFFECTIF];
        yield 'places non renseignées, 10 et plus' => [15, 0, EffectifGroupe::CORRECT];
        yield 'critique sous 6' => [5, 12, EffectifGroupe::CRITIQUE];
        yield 'critique même complet' => [5, 5, EffectifGroupe::CRITIQUE];
        yield 'petit groupe à 6' => [6, 10, EffectifGroupe::A_COMPLETER];
        yield 'petit groupe à une place près' => [9, 10, EffectifGroupe::A_COMPLETER];
        yield 'petit groupe plein' => [8, 8, EffectifGroupe::COMPLET];
        yield 'dix places pleines' => [10, 10, EffectifGroupe::COMPLET];
        yield '11 places, 9 joueurs' => [9, 11, EffectifGroupe::SOUS_EFFECTIF];
        yield '12 places, 6 joueurs' => [6, 12, EffectifGroupe::SOUS_EFFECTIF];
        yield '12 places, 9 joueurs' => [9, 12, EffectifGroupe::SOUS_EFFECTIF];
        yield '12 places, 10 joueurs' => [10, 12, EffectifGroupe::CORRECT];
        yield '12 places pleines' => [12, 12, EffectifGroupe::COMPLET];
        yield '20 places, la moitié' => [10, 20, EffectifGroupe::SOUS_EFFECTIF];
        yield '20 places, plus de la moitié' => [11, 20, EffectifGroupe::CORRECT];
        yield '40 places, la moitié' => [20, 40, EffectifGroupe::SOUS_EFFECTIF];
        yield '40 places, plus de la moitié' => [21, 40, EffectifGroupe::CORRECT];
    }

    /** @param non-empty-list<?int> $historique */
    #[DataProvider('parcours')]
    public function testFideliteAuGroupe(array $historique, FideliteGroupe $attendu): void
    {
        static::assertSame($attendu, FideliteGroupe::pour($historique));
    }

    /** @return iterable<string, array{non-empty-list<?int>, FideliteGroupe}> */
    public static function parcours(): iterable
    {
        yield 'première participation' => [[1], FideliteGroupe::NOUVEAU];
        yield 'GN passés avant la première participation' => [[null, null, 1], FideliteGroupe::NOUVEAU];
        yield 'même groupe sans trou' => [[null, 1, 1, 1], FideliteGroupe::FIDELE];
        yield 'même groupe avec un GN manqué' => [[1, null, 1], FideliteGroupe::FAUTE_DE_MIEUX];
        yield 'retour après un autre groupe' => [[1, 2, 1], FideliteGroupe::OPPORTUNISTE];
        yield 'resté après son retour' => [[1, 2, 1, 1], FideliteGroupe::OPPORTUNISTE];
        yield 'resté dans le nouveau groupe' => [[1, 2, 2], FideliteGroupe::A_CHANGE];
        yield 'vient de changer' => [[1, 1, 2], FideliteGroupe::A_CHANGE];
    }
}
