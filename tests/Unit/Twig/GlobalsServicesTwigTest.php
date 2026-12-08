<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * Un appel Twig à une méthode absente d'un service global (`personnageService.allRenomme(p)`) ne casse qu'au rendu
 * de la page. Ce test lit les services globaux déclarés dans config/packages/twig.yaml et vérifie que chaque
 * `global.methode` des templates correspond à une méthode publique, comme Twig la résout : nom exact, ou préfixé
 * de get, is ou has, sans tenir compte de la casse.
 */
#[Group('unit')]
final class GlobalsServicesTwigTest extends TestCase
{
    /**
     * Appels connus pour viser une méthode inexistante, à corriger à part.
     *
     * @var list<string>
     */
    private const array ANOMALIES_CONNUES = [
        'personnageService.PersonnagesCompetenceGn',
    ];

    /** @return iterable<string, array{string, string, string}> */
    public static function appelsProvider(): iterable
    {
        $racine = \dirname(__DIR__, 3);
        $config = Yaml::parseFile($racine . '/config/packages/twig.yaml');
        $services = [];
        foreach ($config['twig']['globals'] ?? [] as $nom => $valeur) {
            if (\is_string($valeur) && str_starts_with($valeur, '@')) {
                $services[$nom] = substr($valeur, 1);
            }
        }

        $motif = '/\b(' . implode('|', array_map(preg_quote(...), array_keys($services))) . ')\.(\w+)/';
        $vus = [];
        $templates = (new Finder())
            ->files()
            ->in($racine . '/templates')
            ->name('*.twig');
        foreach ($templates as $fichier) {
            preg_match_all($motif, $fichier->getContents(), $appels, \PREG_SET_ORDER);
            foreach ($appels as [, $global, $methode]) {
                $cle = $global . '.' . $methode;
                if (isset($vus[$cle]) || \in_array($cle, self::ANOMALIES_CONNUES, true)) {
                    continue;
                }
                $vus[$cle] = true;

                yield $cle . ' (' . $fichier->getRelativePathname() . ')' => [$services[$global], $methode, $fichier->getRelativePathname()];
            }
        }
    }

    #[DataProvider('appelsProvider')]
    public function testLaMethodeAppeleeExiste(string $classe, string $methode, string $template): void
    {
        $methodes = array_map(strtolower(...), array_map(static fn (\ReflectionMethod $m): string => $m->getName(), (new \ReflectionClass($classe))->getMethods(\ReflectionMethod::IS_PUBLIC)));

        $candidats = array_map(strtolower(...), [$methode, 'get' . $methode, 'is' . $methode, 'has' . $methode]);

        static::assertNotEmpty(array_intersect($candidats, $methodes), \sprintf('%s appelle %s::%s, qui n\'existe pas.', $template, $classe, $methode));
    }
}
