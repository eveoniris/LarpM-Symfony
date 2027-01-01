<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Groupe;
use App\Entity\Territoire;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[Group('GRP-01')]
class GroupeRichesseTest extends TestCase
{
    public function testRichesseDesTerritoiresCompteTriple(): void
    {
        $groupe = new Groupe();
        $groupe->setRichesse(5);
        foreach ([10, 4] as $richesse) {
            $territoire = $this->createStub(Territoire::class);
            $territoire->method('getRichesse')->willReturn($richesse);
            $groupe->addTerritoire($territoire);
        }

        $this->assertSame(47, $groupe->getRichesseTotale());
    }
}
