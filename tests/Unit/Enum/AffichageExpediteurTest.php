<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Entity\Personnage;
use App\Enum\AffichageExpediteur;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
class AffichageExpediteurTest extends TestCase
{
    /** @return iterable<string, array{AffichageExpediteur, ?string, string}> */
    public static function rendus(): iterable
    {
        yield 'nom seul' => [AffichageExpediteur::NOM, 'Le Rouge', 'Aldric'];
        yield 'surnom' => [AffichageExpediteur::SURNOM, 'Le Rouge', 'Le Rouge'];
        yield 'les deux' => [AffichageExpediteur::LES_DEUX, 'Le Rouge', 'Aldric (Le Rouge)'];
        yield 'surnom absent, repli sur le nom' => [AffichageExpediteur::SURNOM, null, 'Aldric'];
        yield 'les deux sans surnom' => [AffichageExpediteur::LES_DEUX, null, 'Aldric'];
    }

    #[DataProvider('rendus')]
    public function testFormater(AffichageExpediteur $choix, ?string $surnom, string $attendu): void
    {
        $personnage = (new Personnage())
            ->setNom('Aldric')
            ->setSurnom($surnom);

        static::assertSame($attendu, $choix->formater($personnage));
    }

    public function testChaqueCasADesLibelleFrancais(): void
    {
        foreach (AffichageExpediteur::cases() as $cas) {
            static::assertNotSame('', $cas->libelle());
        }
        static::assertSame(['nom', 'surnom', 'les_deux'], array_map(static fn (AffichageExpediteur $cas): string => $cas->value, AffichageExpediteur::cases()));
    }
}
