<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Fleuve;
use App\Entity\ZoneMaritime;
use App\Service\NavireLocalisationTexte;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NavireLocalisationTexteTest extends TestCase
{
    private NavireLocalisationTexte $localisation;

    protected function setUp(): void
    {
        $this->localisation = new NavireLocalisationTexte();
    }

    /** @return iterable<string, array{string, int, list<string|null>}> */
    public static function textes(): iterable
    {
        yield 'un seul lieu vaut pour tous' => ['Côte impériale', 2, ['Côte impériale', 'Côte impériale']];
        yield 'quantités en tête' => ["2 mer A, 1 mer B et 1 mer C\n1 port D", 5, ['2 mer A', '2 mer A', '1 mer B', '1 mer C', '1 port D']];
        yield 'trop peu de textes' => ["1 mer A\n1 mer B", 3, ['1 mer A', '1 mer B', null]];
        yield 'trop de textes' => ['9 mer A', 2, ['9 mer A', '9 mer A']];
        yield 'sans texte' => [' ', 2, [null, null]];
    }

    /** @param list<string|null> $attendu */
    #[DataProvider('textes')]
    public function testUnTexteParNavire(string $texte, int $nombre, array $attendu): void
    {
        static::assertSame($attendu, $this->localisation->repartir($texte, $nombre));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function zones(): iterable
    {
        yield 'accents, casse et pluriel' => ['1 Navire à la baie des naufrageurs', 'Baie des Naufrageurs'];
        yield 'deux orthographes de la Vilayet' => ['Nord de la mer de la Villayet', 'Nord de la Vilayet'];
        yield 'territoire du même nom' => ['Kambuja', null];
        yield 'mer citée comme telle' => ['Mer de Kambuja', 'Mer de Kambuja'];
        yield 'deux zones possibles' => ['Entre la baie des naufrageurs et le nord de la Vilayet', null];
        yield 'inconnu' => ['Quelque part', null];
    }

    #[DataProvider('zones')]
    public function testZoneReconnueSeulementSansAmbiguite(string $texte, ?string $attendu): void
    {
        $zones = array_map(static fn (string $nom): ZoneMaritime => new ZoneMaritime($nom, '{}'), ['Baie des Naufrageurs', 'Nord de la Vilayet', 'Mer de Kambuja']);

        static::assertSame($attendu, $this->localisation->trouverZone($texte, $zones)?->getNom());
    }

    public function testUnFleuveDoitEtreCiteCommeTel(): void
    {
        $fleuves = [new Fleuve('Rivière Noire', '{}'), new Fleuve('Khorgas', '{}')];

        static::assertSame('Khorgas', $this->localisation->trouverFleuve('Sur le fleuve KHORGAS', $fleuves)?->getNom());
        static::assertNull($this->localisation->trouverFleuve('Côte noire', $fleuves));
    }
}
