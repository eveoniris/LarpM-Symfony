<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Construction;
use App\Entity\Groupe;
use App\Entity\GroupeGn;
use App\Entity\GroupeHasIngredient;
use App\Entity\GroupeHasRessource;
use App\Entity\Ingredient;
use App\Entity\Ressource;
use App\Entity\Territoire;
use App\Service\EconomieService;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class EconomieServiceTest extends TestCase
{
    public function testBilanCumuleGroupesEtTerritoires(): void
    {
        $fer = $this->avecId(new Ressource(), 1)->setLabel('Fer');
        $bois = $this->avecId(new Ressource(), 2)->setLabel('Bois');
        $lotus = $this->avecId(new Ingredient(), 7)->setLabel('Lotus');
        $port = $this->avecId(new Construction(), 3)->setLabel('Port');

        $nord = (new Territoire())
            ->setNom('Nord')
            ->setTresor(10);
        $nord->addExportation($fer);
        $nord->addExportation($bois);
        $nord->addIngredient($lotus);
        $nord->addConstruction($port);

        $sud = (new Territoire())
            ->setNom('Sud')
            ->setTresor(5);
        $sud->addExportation($bois);
        $sud->addConstruction($port);

        $groupeA = (new Groupe())->setRichesse(100);
        $groupeA->addTerritoire($nord);
        $groupeA->addGroupeHasRessource(
            (new GroupeHasRessource())
                ->setRessource($fer)
                ->setQuantite(4),
        );
        $groupeA->addGroupeHasIngredient(
            (new GroupeHasIngredient())
                ->setIngredient($lotus)
                ->setQuantite(2),
        );

        $groupeB = (new Groupe())->setRichesse(50);
        $groupeB->addTerritoire($sud);

        $bilan = (new EconomieService())->bilan([
            (new GroupeGn())->setGroupe($groupeA),
            (new GroupeGn())->setGroupe($groupeB),
        ]);

        // 100 + 50 de richesse, 10 + 5 de trésor
        static::assertSame(165, $bilan['masseMonetaire']);

        // Fer : 4 en stock + 1 territoire ; Bois : 2 territoires ; tri décroissant
        static::assertSame([1, 2], array_keys($bilan['ressources']));
        static::assertSame(5, $bilan['ressources'][1]['nombre']);
        static::assertSame([$nord], $bilan['ressources'][1]['territoires']);
        static::assertSame(2, $bilan['ressources'][2]['nombre']);
        static::assertSame([$nord, $sud], $bilan['ressources'][2]['territoires']);

        static::assertSame(3, $bilan['ingredients'][7]['nombre']);
        static::assertSame('Lotus', $bilan['ingredients'][7]['label']);

        static::assertSame(2, $bilan['constructions'][3]['nombre']);
        static::assertSame([$nord, $sud], $bilan['constructions'][3]['territoires']);
    }

    public function testBilanVide(): void
    {
        static::assertSame(['masseMonetaire' => 0, 'ressources' => [], 'ingredients' => [], 'constructions' => []], (new EconomieService())->bilan([]));
    }

    /**
     * @template T of object
     *
     * @param T $entite
     *
     * @return T
     */
    private function avecId(object $entite, int $id): object
    {
        (new ReflectionProperty($entite, 'id'))->setValue($entite, $id);

        return $entite;
    }
}
