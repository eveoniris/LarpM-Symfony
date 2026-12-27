<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Statistique;

use App\Service\Statistique\Tableau;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
class TableauTest extends TestCase
{
    public function testComparaisonAligneLesColonnesParLibelle(): void
    {
        $tableau = Tableau::comparaison(
            'Titre',
            'Classe',
            ['GN 1', 'GN 2'],
            [
                [['label' => 'Guerrier', 'value' => 2]],
                [['label' => 'Mage', 'value' => 3]],
            ],
        );

        static::assertSame(['Classe', 'GN 1', 'GN 2'], $tableau->entetes);
        static::assertSame([['Guerrier', 2, 0], ['Mage', 0, 3]], $tableau->lignes);
    }

    public function testBarresTrieGardeDixLignesPuisAutresSansLesLignesVides(): void
    {
        $lignes = [['Vide', 0]];
        for ($i = 1; $i <= 12; ++$i) {
            $lignes[] = ['L' . $i, $i];
        }

        $barres = (new Tableau('Titre', ['Libellé', 'GN'], $lignes))->barres();

        static::assertSame(['L12', 'L11', 'L10', 'L9', 'L8', 'L7', 'L6', 'L5', 'L4', 'L3', 'Autres'], $barres['labels']);
        static::assertSame([12, 11, 10, 9, 8, 7, 6, 5, 4, 3, 3], $barres['datasets'][0]['data']);
    }

    public function testBarresTrieSurLeTotalDeTousLesGn(): void
    {
        $tableau = new Tableau('Titre', ['Libellé', 'GN 1', 'GN 2'], [['Aube', 0, 1], ['Zèbre', 0, 9]]);

        static::assertSame(['Zèbre', 'Aube'], $tableau->barres()['labels']);
    }

    public function testEntetesCsvNeutraliseLesFormules(): void
    {
        $tableau = new Tableau('Titre', ['Libellé', '=cmd'], []);

        static::assertSame(['Libellé', "'=cmd"], $tableau->entetesCsv());
    }

    public function testLignesCsvNeutraliseLesFormules(): void
    {
        $tableau = new Tableau('Titre', ['Libellé', 'GN'], [['=1+1', -2]]);

        static::assertSame([["'=1+1", -2]], $tableau->lignesCsv());
    }
}
