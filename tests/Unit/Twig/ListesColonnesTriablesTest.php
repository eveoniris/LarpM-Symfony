<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Repository\AgeRepository;
use App\Repository\AutreMondeRepository;
use App\Repository\BaseRepository;
use App\Repository\BonusRepository;
use App\Repository\CosmogonieRepository;
use App\Repository\DebriefingRepository;
use App\Repository\DocumentRepository;
use App\Repository\EspeceRepository;
use App\Repository\GroupeRepository;
use App\Repository\IntrigueRepository;
use App\Repository\LevelRepository;
use App\Repository\MerveilleRepository;
use App\Repository\RestrictionRepository;
use App\Repository\RumeurRepository;
use App\Repository\SecondaryGroupRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Un en-tête de colonne `{'field': 'x'}` de templates/_partials/thead.twig envoie `order_by=x` et affiche la flèche
 * de tri, mais le repository ne trie que sur les clés déclarées dans sortAttributes(). Ce test lit les en-têtes des
 * listes paginées et vérifie que chaque `field` se résout en une clé déclarée (BaseRepository::resolveSortKey, donc
 * clé, clé préfixée par l'alias ou expression déclarée). Une colonne sans sens de tri (collection) ne doit pas avoir
 * de `field`.
 *
 * technologie/list est volontairement absente : la colonne « secret » y est déclarée par la PR #240 (issue/15-tri-technologies),
 * à ajouter à la table une fois #240 fusionnée.
 *
 * Seules les listes de la table ci-dessous sont couvertes : un template de liste dont le repository n'est pas celui du
 * même nom (ou qui ne passe pas par searchPaginated) doit y être ajouté avec son repository.
 */
#[Group('unit')]
final class ListesColonnesTriablesTest extends TestCase
{
    /** @var array<string, class-string<BaseRepository>> template => repository utilisé par le contrôleur de la liste */
    private const LISTES = [
        'age/list.twig' => AgeRepository::class,
        'autreMonde/list.twig' => AutreMondeRepository::class,
        'bonus/list.twig' => BonusRepository::class,
        'cosmogonie/list.twig' => CosmogonieRepository::class,
        'debriefing/list.twig' => DebriefingRepository::class,
        'document/list.twig' => DocumentRepository::class,
        'espece/list.twig' => EspeceRepository::class,
        'groupe/list.twig' => GroupeRepository::class,
        'groupeSecondaire/list.twig' => SecondaryGroupRepository::class,
        'intrigue/list.twig' => IntrigueRepository::class,
        'level/list.twig' => LevelRepository::class,
        'merveille/list.twig' => MerveilleRepository::class,
        'restriction/list.twig' => RestrictionRepository::class,
        'rumeur/list.twig' => RumeurRepository::class,
    ];

    /** @return iterable<string, array{string, string, class-string<BaseRepository>}> */
    public static function colonnesProvider(): iterable
    {
        $racine = \dirname(__DIR__, 3);
        foreach (self::LISTES as $template => $repository) {
            $source = (string) file_get_contents($racine . '/templates/' . $template);
            preg_match_all('/[\'"]field[\'"]\s*:\s*[\'"]([^\'"]+)[\'"]/', $source, $champs);
            foreach (array_unique($champs[1]) as $champ) {
                yield $template . ' : ' . $champ => [$template, $champ, $repository];
            }
        }
    }

    /** @param class-string<BaseRepository> $repository */
    #[DataProvider('colonnesProvider')]
    public function testLaColonneTriableEstDeclareeDansSortAttributes(string $template, string $champ, string $repository): void
    {
        // Le tri ne dépend ni de la base ni des services du constructeur : seuls l'alias et sortAttributes() servent.
        $instance = (new \ReflectionClass($repository))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(BaseRepository::class, 'alias'))->setValue($instance, $repository::getEntityAlias());

        static::assertNotNull(
            $instance->resolveSortKey($champ),
            \sprintf('%s : la colonne « %s » est triable mais absente de %s::sortAttributes() (ajouter la clé, ou retirer `field` de l\'en-tête).', $template, $champ, $repository),
        );
    }

    public function testLesTemplatesDeLaTableExistentEtUtilisentLeThead(): void
    {
        $racine = \dirname(__DIR__, 3);
        foreach (array_keys(self::LISTES) as $template) {
            static::assertFileExists($racine . '/templates/' . $template);
            static::assertStringContainsString('_partials/thead.twig', (string) file_get_contents($racine . '/templates/' . $template), $template);
        }
    }
}
