<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Les référentiels sont rangés dans « Règles » et « Fanatisme » dans « Univers » :
 * chaque rôle ne voit que les liens des pages qui lui sont ouvertes.
 */
#[Group('functional')]
class MenuReferentielsTest extends WebTestCase
{
    private const REFERENTIELS = ['Langues', 'Ingredients', 'Ressources', 'Monnaie', 'Qualité', 'Titres', 'Appelations'];

    /** @return array<string, string> libellé => adresse des liens d'un menu */
    private function liens(Crawler $crawler, string $menu): array
    {
        $liens = [];
        $crawler
            ->filter('nav li.nav-item.dropdown')
            ->each(static function (Crawler $item) use ($menu, &$liens): void {
                if (trim($item->filter('a.dropdown-toggle')->first()->text()) !== $menu) {
                    return;
                }
                $item->filter('a.dropdown-item')->each(static function (Crawler $a) use (&$liens): void {
                    $liens[trim($a->text())] = (string) $a->attr('href');
                });
            });

        return $liens;
    }

    /**
     * @param list<string> $regles liens attendus dans « Règles »
     */
    #[TestWith(['ROLE_ADMIN', self::REFERENTIELS, true])]
    #[TestWith(['ROLE_SCENARISTE', self::REFERENTIELS, true])]
    #[TestWith(['ROLE_REGLE', ['Langues', 'Ingredients'], true])]
    #[TestWith(['ROLE_COHERENCE', ['Langues'], false])]
    #[TestWith(['ROLE_ORGA', [], true])]
    #[TestWith(['ROLE_USER', [], false])]
    public function testLiensDesReferentielsSelonLeRole(string $role, array $regles, bool $fanatisme): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $crawler = $client->request('GET', '/');
        $menuRegles = $this->liens($crawler, 'Règles');
        $menuUnivers = $this->liens($crawler, 'Univers');
        $menuJeu = $this->liens($crawler, 'Jeu');

        foreach (self::REFERENTIELS as $libelle) {
            static::assertSame(in_array($libelle, $regles, true), array_key_exists($libelle, $menuRegles), $libelle);
            static::assertArrayNotHasKey($libelle, $menuJeu);
        }
        static::assertSame($fanatisme, array_key_exists('Fanatisme', $menuUnivers));
        static::assertArrayNotHasKey('Fanatisme', $menuJeu);

        $visibles = array_intersect_key($menuRegles, array_flip(self::REFERENTIELS));
        if ($fanatisme) {
            $visibles['Fanatisme'] = $menuUnivers['Fanatisme'];
        }
        foreach ($visibles as $adresse) {
            $client->request('GET', $adresse);
            static::assertResponseIsSuccessful($adresse);
        }
    }

    public function testVisiteurAnonymeNeVoitAucunReferentiel(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/');

        $liens = $this->liens($crawler, 'Règles') + $this->liens($crawler, 'Univers');
        foreach ([...self::REFERENTIELS, 'Fanatisme'] as $libelle) {
            static::assertArrayNotHasKey($libelle, $liens);
        }
    }
}
