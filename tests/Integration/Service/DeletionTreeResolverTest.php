<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Territoire;
use App\Service\DeletionTreeResolver;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Racines et cascades parmi les entités supprimées d'un même flush. Les territoires (rattachés à un
 * territoire parent) servent de chaîne : seules les métadonnées Doctrine sont lues, rien n'est enregistré.
 */
#[Group('integration')]
final class DeletionTreeResolverTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private DeletionTreeResolver $resolver;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->resolver = new DeletionTreeResolver();
    }

    public function testUneEntiteSupprimeeSeuleEstUneRacine(): void
    {
        $fief = $this->territoire();

        $arbre = $this->resolver->resolve($this->em, self::suppressions($fief));

        static::assertSame([spl_object_id($fief) => $fief], $arbre['roots']);
        static::assertSame([], $arbre['cascade']);
    }

    public function testLesDescendantsSupprimesSontComptesDansLaRacine(): void
    {
        [$baronnie, $comte, $fief] = $this->chaine(3);

        $arbre = $this->resolver->resolve($this->em, self::suppressions($fief, $comte, $baronnie));

        static::assertSame([spl_object_id($baronnie) => $baronnie], $arbre['roots']);
        static::assertSame([spl_object_id($baronnie) => [Territoire::class => 2]], $arbre['cascade']);
    }

    /** Le parent n'est pas supprimé dans ce flush : l'enfant reste une racine. */
    public function testUnParentConserveNeFaitPasDeLEnfantUneCascade(): void
    {
        [, $fief] = $this->chaine(2);

        $arbre = $this->resolver->resolve($this->em, self::suppressions($fief));

        static::assertSame([spl_object_id($fief) => $fief], $arbre['roots']);
        static::assertSame([], $arbre['cascade']);
    }

    /** Deux entités qui se désignent l'une l'autre : chacune est journalisée. */
    public function testUnCycleFaitDeChaqueEntiteUneRacine(): void
    {
        $nord = $this->territoire();
        $sud = $this->territoire()->setTerritoire($nord);
        $nord->setTerritoire($sud);

        $arbre = $this->resolver->resolve($this->em, self::suppressions($nord, $sud));

        static::assertCount(2, $arbre['roots']);
        static::assertSame([], $arbre['cascade']);
    }

    /** Dix niveaux sous la racine : la profondeur maximale est atteinte, le rattachement tient. */
    public function testUneChaineDeOnzeNiveauxResteRattacheeALaRacine(): void
    {
        $chaine = $this->chaine(11);

        $arbre = $this->resolver->resolve($this->em, self::suppressions(...$chaine));

        static::assertSame([spl_object_id($chaine[0]) => $chaine[0]], $arbre['roots']);
        static::assertSame([spl_object_id($chaine[0]) => [Territoire::class => 10]], $arbre['cascade']);
    }

    /** Au-delà de la profondeur maximale, l'entité était comptée sous un ancêtre jamais journalisé. */
    public function testAuDelaDeLaProfondeurMaximaleAucuneSuppressionNEstPerdue(): void
    {
        $chaine = $this->chaine(12);

        $arbre = $this->resolver->resolve($this->em, self::suppressions(...$chaine));

        static::assertSame([spl_object_id($chaine[0]), spl_object_id($chaine[11])], array_keys($arbre['roots']));
        foreach (array_keys($arbre['cascade']) as $racine) {
            static::assertArrayHasKey($racine, $arbre['roots'], 'Toute cascade est rattachée à une racine journalisée');
        }

        $comptees = \count($arbre['roots']) + array_sum(array_map(array_sum(...), $arbre['cascade']));
        static::assertSame(12, $comptees);
    }

    /**
     * Territoires rattachés chacun au précédent, du plus haut au plus bas.
     *
     * @return list<Territoire>
     */
    private function chaine(int $longueur): array
    {
        $chaine = [];
        $parent = null;
        for ($i = 0; $i < $longueur; ++$i) {
            $parent = $this->territoire()->setTerritoire($parent);
            $chaine[] = $parent;
        }

        return $chaine;
    }

    private function territoire(): Territoire
    {
        return new Territoire();
    }

    /** @return array<int, object> */
    private static function suppressions(object ...$entites): array
    {
        $suppressions = [];
        foreach ($entites as $entite) {
            $suppressions[spl_object_id($entite)] = $entite;
        }

        return $suppressions;
    }
}
