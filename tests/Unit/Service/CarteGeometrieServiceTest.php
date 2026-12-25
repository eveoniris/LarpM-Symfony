<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Enum\CarteSymboleType;
use App\Enum\IconeConstruction;
use App\Service\CarteGeometrieService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CarteGeometrieServiceTest extends TestCase
{
    /** @return iterable<string, array{bool, string, string, ?int}> */
    public static function traces(): iterable
    {
        yield 'polygone fermé' => [true, 'Polygon', '[[[0,0],[1,0],[1,-1],[0,0]]]', null];
        yield 'polygone ouvert' => [false, 'Polygon', '[[[0,0],[1,0],[1,-1],[2,-2]]]', null];
        yield 'polygone trop court' => [false, 'Polygon', '[[[0,0],[1,0],[0,0]]]', null];
        yield 'polygone vide' => [false, 'Polygon', '[]', null];
        yield 'hors de la carte' => [false, 'Polygon', '[[[0,0],[900,0],[1,-1],[0,0]]]', null];
        yield 'coordonnées en texte' => [false, 'Polygon', '[[["a","b"],[1,0],[1,-1],["a","b"]]]', null];
        yield 'multipolygone' => [true, 'MultiPolygon', '[[[[0,0],[1,0],[1,-1],[0,0]]]]', null];
        yield 'point' => [true, 'Point', '[12.5,-40]', null];
        yield 'flèche' => [true, 'LineString', '[[0,0],[1,-1]]', 2];
        yield 'flèche à trois points' => [false, 'LineString', '[[0,0],[1,-1],[2,-2]]', 2];
        yield 'type inconnu' => [false, 'Circle', '[0,0]', null];
    }

    #[DataProvider('traces')]
    public function testValidation(bool $attendu, string $type, string $coordonnees, ?int $points): void
    {
        $geojson = \sprintf('{"type":"Feature","geometry":{"type":"%s","coordinates":%s}}', $type, $coordonnees);

        static::assertSame($attendu, (new CarteGeometrieService())->estValide($geojson, [$type], $points));
    }

    public function testRefuseUnTypeNonDemandeEtUnTexteQuelconque(): void
    {
        $service = new CarteGeometrieService();

        static::assertFalse($service->estValide('{"type":"Feature","geometry":{"type":"Point","coordinates":[1,-1]}}', ['Polygon']));
        static::assertFalse($service->estValide('pas du json', ['Polygon']));
        static::assertFalse($service->estValide('{"type":"Feature","geometry":null}', ['Polygon']));
    }

    public function testChaqueIconeExiste(): void
    {
        $dossier = \dirname(__DIR__, levels: 3) . '/public/img/magna-carta/';

        static::assertFileExists($dossier . 'fond.jpg');
        foreach (IconeConstruction::cases() as $icone) {
            static::assertFileExists($dossier . $icone->getImage());
        }
        foreach (CarteSymboleType::cases() as $type) {
            null === $type->getImage() || static::assertFileExists($dossier . $type->getImage());
        }
    }
}
