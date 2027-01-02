<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Service\StockLocalisationService;
use App\Service\StockObjetService;
use App\Service\StockTagService;
use App\Tests\Support\CompteStockTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Choix du nombre de lignes, en bas des listes d'objets et d'étiquettes.
 */
#[Group('functional')]
final class LignesParPageTest extends WebTestCase
{
    use CompteStockTrait;

    private KernelBrowser $client;

    private function connecter(bool $beta): void
    {
        $this->client = static::createClient();
        $admin = $this->compteStock('ROLE_STOCK_ADMIN');
        $admin->setUiBeta($beta);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($admin);
    }

    /** @return list<string> */
    private static function tailles(Crawler $page): array
    {
        return $page->filter('.gs-tailles a')->each(static fn (Crawler $a): string => $a->text());
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testListeDesObjets(bool $beta): void
    {
        $this->connecter($beta);
        $lieu = static::getContainer()->get(StockLocalisationService::class)->creer('Longère', 'LON');
        $tag = (int) static::getContainer()->get(StockTagService::class)->creer('Bois')->getId();
        for ($i = 1; $i <= 80; ++$i) {
            static::getContainer()
                ->get(StockObjetService::class)
                ->creer([
                    'numero' => sprintf('A-%03d', $i),
                    'nom' => $i <= 78 ? 'Banc' : 'Table',
                    'nature' => 'RP',
                    'localisation' => $lieu,
                    'etat' => 'Bon état',
                    'proprietaire' => 'Eveoniris',
                    'nombre' => 1,
                    'unite' => 'U',
                ], [$tag]);
        }
        static::getContainer()->get(EntityManagerInterface::class)->clear();

        $page = $this->client->request('GET', '/gestion-stock/objets?page=2');
        static::assertSame(['25', '75', '150', '300'], self::tailles($page));
        static::assertSame('25', $page->filter('.gs-tailles [aria-current]')->text());
        static::assertCount(25, $page->filter('tbody tr'));

        $page = $this->client->click($page->filter('.gs-tailles')->selectLink('75')->link());
        static::assertCount(75, $page->filter('tbody tr'));
        static::assertSame('75', $page->filter('.gs-tailles [aria-current]')->text());
        static::assertSame('Bois', $page->filter('tbody tr')->last()->filter('td[data-label="Étiquettes"]')->text());

        // Le choix est gardé en changeant de page et en filtrant
        $page = $this->client->click($page->selectLink('Suivant' . ($beta ? '' : ' »'))->link());
        static::assertCount(5, $page->filter('tbody tr'));
        $page = $this->client->request('GET', '/gestion-stock/objets?parPage=75');
        $page = $this->client->submit($page->filter('#gs-filtres-form')->form(['form[q]' => 'Banc']));
        static::assertCount(75, $page->filter('tbody tr'));

        $page = $this->client->click($page->filter('.gs-tailles')->selectLink('300')->link());
        static::assertCount(78, $page->filter('tbody tr'));

        foreach (['999999', '-1', 'abc'] as $valeur) {
            static::assertCount(25, $this->client->request('GET', '/gestion-stock/objets?parPage=' . $valeur)->filter('tbody tr'));
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testListeDesEtiquettes(bool $beta): void
    {
        $this->connecter($beta);
        static::assertSame([], self::tailles($this->client->request('GET', '/gestion-stock/etiquettes')));
        for ($i = 1; $i <= 80; ++$i) {
            static::getContainer()->get(StockTagService::class)->creer(sprintf('E%03d', $i));
        }

        $page = $this->client->request('GET', '/gestion-stock/etiquettes');
        static::assertSame(['75', '150', '300'], self::tailles($page));
        static::assertCount(75, $page->filter('tbody tr'));
        static::assertCount(5, $this->client->request('GET', '/gestion-stock/etiquettes?page=2')->filter('tbody tr'));
        static::assertCount(80, $this->client->click($page->filter('.gs-tailles')->selectLink('150')->link())->filter('tbody tr'));
    }
}
