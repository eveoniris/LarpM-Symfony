<?php

declare(strict_types=1);

namespace App\Tests\Functional\Liste;

use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Listes paginées qui lisaient elles-mêmes tri, limite et page : un tri inconnu ou calculé ne fait plus planter la page,
 * et la page demandée est bien celle affichée.
 */
#[Group('functional')]
final class TriEtPaginationTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
    }

    /** @return iterable<string, array{string, string}> */
    public static function tris(): iterable
    {
        foreach (['/background', '/lignee', '/territoire/fief', '/personnage/list'] as $liste) {
            yield $liste . ' champ inconnu' => [$liste, 'inexistant'];
            yield $liste . ' champ calculé' => [$liste, 'heroisme'];
            yield $liste . ' id décroissant' => [$liste, 'id'];
        }
        yield 'fiefs par groupe' => ['/territoire/fief', 'tgr.nom'];
        yield 'personnages par groupe' => ['/personnage/list', 'groupe'];
        yield 'personnages par classe' => ['/personnage/list', 'classe'];
    }

    /** Le tri par groupe garde les personnages sans groupe. */
    public function testLeTriParGroupeGardeLesPersonnagesSansGroupe(): void
    {
        PersonnageFactory::createOne(['nom' => 'Solitaire']);

        $crawler = $this->client->request('GET', '/personnage/list?order_by=groupe&limit=100');

        static::assertResponseIsSuccessful();
        static::assertStringContainsString('Solitaire', $crawler->filter('table')->text());
    }

    #[DataProvider('tris')]
    public function testUnTriQuelconqueAfficheLaListe(string $liste, string $tri): void
    {
        $this->client->request('GET', $liste . '?order_by=' . $tri . '&order_dir=DESC');

        static::assertResponseIsSuccessful($liste . ' trié par ' . $tri);
    }

    public function testLaPageDemandeeEstAffichee(): void
    {
        // 25 lignes par page au moins (25, 50 ou 100 au choix) : 26 personnages, le dernier passe en page 2
        foreach (range(start: 1, end: 26) as $rang) {
            PersonnageFactory::createOne(['nom' => \sprintf('Personnage %02d', $rang)]);
        }

        $noms = fn (int $page): array => $this->client
            ->request('GET', '/personnage/list?order_by=nom&order_dir=ASC&limit=25&page=' . $page)
            ->filter('td.personnage-list-column-nom a')
            ->each(static fn ($lien): string => trim($lien->text()));

        static::assertCount(25, $noms(1));
        static::assertSame('Personnage 01', $noms(1)[0]);
        static::assertSame(['Personnage 26'], $noms(2));
    }
}
