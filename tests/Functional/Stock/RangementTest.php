<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Entity\StockLocalisation;
use App\Repository\StockRangementRepository;
use App\Service\StockLocalisationService;
use App\Service\StockRangementService;
use App\Tests\Factory\UserFactory;
use App\Tests\Support\CompteStockTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Onglet « Rangements » de la gestion du stock.
 */
#[Group('functional')]
final class RangementTest extends WebTestCase
{
    use CompteStockTrait;

    private KernelBrowser $client;

    private StockLocalisation $longere;

    private StockLocalisation $village;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $localisations = static::getContainer()->get(StockLocalisationService::class);
        $this->longere = $localisations->creer('Longère', 'LON');
        $this->village = $localisations->creer('Village', 'VFO');
    }

    private function connecter(string $role): void
    {
        $this->client->loginUser($this->compteStock($role));
    }

    private function idRangement(string $code, StockLocalisation $localisation): int
    {
        $rangement = static::getContainer()->get(StockRangementRepository::class)->findOneBy(['code' => $code, 'localisation' => $localisation->getId()]);
        static::assertNotNull($rangement);

        return (int) $rangement->getId();
    }

    public function testFiltreParLocalisation(): void
    {
        $this->connecter('ROLE_STOCK_ADMIN');
        $page = $this->client->request('GET', '/gestion-stock/rangements');
        static::assertCount(0, $page->filter('#rangements'));
        static::assertCount(3, $page->filter('#gs-localisation option'));

        $page = $this->client->request('GET', '/gestion-stock/rangements?localisation=' . $this->longere->getId());
        $codes = $page->filter('#rangements td[data-label="Code"]')->each(static fn ($case): string => $case->text());
        static::assertCount(27, $codes);
        static::assertSame(['NA (hors rangement)', 'LA', 'LB'], array_slice($codes, 0, 3));
        static::assertCount(27, $page->filter('#rangements a[href$="/modifier"]'));
    }

    public function testDecrireUnRangement(): void
    {
        $id = $this->idRangement('LA', $this->longere);
        $this->connecter('RESPONSABLE:LON');
        $formulaire = $this->client
            ->request('GET', '/gestion-stock/rangements/' . $id . '/modifier')
            ->filter('form[name="form"]')
            ->form();
        $formulaire->setValues(['form' => ['type' => 'Caisse', 'couleur' => 'Rouge', 'commentaire' => 'Bougies']]);
        $this->client->submit($formulaire);
        static::assertResponseRedirects('/gestion-stock/rangements?localisation=' . $this->longere->getId());
        $ligne = $this->client
            ->followRedirect()
            ->filter('#rangements tbody tr')
            ->eq(1)
            ->filter('td')
            ->each(static fn ($case): string => $case->text());
        static::assertSame(['LA', 'Caisse', 'Rouge', 'Bougies'], array_slice($ligne, 0, 4));

        $page = $this->client->request('GET', '/gestion-stock/objets/nouveau');
        static::assertStringContainsString('LON / LA — Caisse Rouge, Bougies', $page->filter('#form_rangement')->text());

        // Un rangement décrit empêche de supprimer sa localisation.
        $this->expectExceptionMessage('1 rangement(s) en dépendent');
        $longere = static::getContainer()->get('doctrine')->getManager()->find(StockLocalisation::class, $this->longere->getId());
        static::assertNotNull($longere);
        static::getContainer()->get(StockLocalisationService::class)->supprimer($longere);
    }

    public function testLeResponsableNeModifieQueSaLocalisation(): void
    {
        $sien = $this->idRangement('LA', $this->longere);
        $autre = static::getContainer()->get(StockRangementService::class)->creer($this->village, 'V1')->getId();
        $this->connecter('RESPONSABLE:LON');

        // Sa localisation s'ouvre directement ; les autres se consultent sans bouton.
        static::assertCount(27, $this->client->request('GET', '/gestion-stock/rangements')->filter('#rangements a[href$="/modifier"]'));
        $page = $this->client->request('GET', '/gestion-stock/rangements?localisation=' . $this->village->getId());
        static::assertCount(2, $page->filter('#rangements tbody tr'));
        static::assertCount(0, $page->filter('a[href$="/modifier"], a[href*="/rangements/nouveau"]'));

        foreach (['/' . $autre . '/modifier', '/nouveau/' . $this->village->getId()] as $adresse) {
            $this->client->request('GET', '/gestion-stock/rangements' . $adresse);
            static::assertResponseRedirects('/access_denied');
        }
        $page = $this->client->request('GET', '/gestion-stock/rangements/' . $sien . '/modifier');
        static::assertResponseIsSuccessful();
        static::assertSame([(string) $this->longere->getId()], $page->filter('#form_localisation option')->extract(['value']));
    }

    public function testLeScenaristeNeVoitPasLOnglet(): void
    {
        $this->connecter('ROLE_SCENARISTE');
        $page = $this->client->request('GET', '/gestion-stock');
        static::assertResponseIsSuccessful();
        static::assertCount(0, $page->filter('a[href="/gestion-stock/rangements"]'));
        $this->client->request('GET', '/gestion-stock/rangements');
        static::assertResponseRedirects('/access_denied');

        $this->connecter('RESPONSABLE:LON');
        static::assertCount(1, $this->client->request('GET', '/gestion-stock')->filter('a[href="/gestion-stock/rangements"]'));
    }
}
