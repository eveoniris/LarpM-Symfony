<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Personnage;
use App\Repository\PersonnageRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Filtres de la liste d'administration des personnages (#252) : bracelet, langue, origine, espèce (et vivant, déjà
 * présent). Le DQL est généré puis analysé par Doctrine, sans exécuter de requête ; les valeurs sont toujours liées.
 */
#[Group('integration')]
final class PersonnageFiltresListeTest extends KernelTestCase
{
    /**
     * @param array<string, mixed> $criteria
     *
     * @return array{string, \Doctrine\ORM\Query}
     */
    private function requete(array $criteria): array
    {
        self::bootKernel();
        $repository = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Personnage::class);
        static::assertInstanceOf(PersonnageRepository::class, $repository);

        $query = $repository->findList($criteria, [], 25, 0);
        // L'analyse du DQL par Doctrine échoue si un champ ou une association n'existe pas.
        $query->getAST();

        return [$query->getDQL(), $query];
    }

    /** @return iterable<string, array{array<string, mixed>, string, string, mixed}> */
    public static function filtreProvider(): iterable
    {
        yield 'vivant' => [['vivant' => true], 'p.vivant = :vivant', 'vivant', true];
        yield 'bracelet oui' => [['bracelet' => true], 'p.bracelet = true', '', null];
        yield 'bracelet non' => [['bracelet' => false], '(p.bracelet = false OR p.bracelet IS NULL)', '', null];
        yield 'langue' => [['langue' => 12], 'pl.personnage = p AND pl.langue = :langueId', 'langueId', 12];
        yield 'origine' => [['origine' => 7], 'p.territoire = :origineId', 'origineId', 7];
        yield 'espece' => [['espece' => 3], 'JOIN esp.personnages pe WHERE esp.id = :especeId AND pe = p', 'especeId', 3];
    }

    /** @param array<string, mixed> $criteria */
    #[DataProvider('filtreProvider')]
    public function testChaqueFiltreProduitUneConditionAvecValeurLiee(array $criteria, string $fragment, string $parametre, mixed $valeur): void
    {
        [$dql, $query] = $this->requete($criteria);

        static::assertStringContainsString($fragment, $dql);
        if ('' !== $parametre) {
            static::assertSame($valeur, $query->getParameter($parametre)?->getValue());
        }
    }

    public function testLaValeurDuFiltreNEstJamaisInjecteeDansLeDql(): void
    {
        $charge = '1 OR 1=1) --';
        foreach (['langue', 'origine', 'espece'] as $filtre) {
            [$dql] = $this->requete([$filtre => $charge]);

            static::assertStringNotContainsString('1=1', $dql, $filtre);
            static::assertStringNotContainsString('--', $dql, $filtre);
        }

        // Le bracelet ne sert qu'à choisir l'une des deux conditions fixes.
        [$dql] = $this->requete(['bracelet' => $charge]);
        static::assertStringNotContainsString('1=1', $dql);
    }

    public function testSansFiltreAucuneConditionSupplementaire(): void
    {
        [$dql] = $this->requete([]);

        foreach (['bracelet', 'langueId', 'origineId', 'especeId', 'vivant'] as $absent) {
            static::assertStringNotContainsString($absent, $dql, $absent);
        }
    }

    public function testLesFiltresSeCombinent(): void
    {
        [$dql, $query] = $this->requete(['bracelet' => true, 'langue' => 1, 'origine' => 2, 'espece' => 3, 'vivant' => false]);

        static::assertSame(4, $query->getParameters()->count());
        static::assertStringContainsString('p.bracelet = true', $dql);
    }
}
