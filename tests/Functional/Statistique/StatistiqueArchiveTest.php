<?php

declare(strict_types=1);

namespace App\Tests\Functional\Statistique;

use App\Entity\Gn;
use App\Repository\StatistiqueArchiveRepository;
use App\Service\StatistiqueDashboardService;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Archives des chiffres d'un GN et évolution d'un GN à l'autre (issue 272, lot 4 : D8 et G6).
 */
#[Group('functional')]
class StatistiqueArchiveTest extends WebTestCase
{
    public function testLesChiffresFigesNeSontPlusRecalcules(): void
    {
        static::createClient();
        $gn = $this->gn('+1 month');
        $autre = $this->gn('+2 months');
        $this->inscrire($gn);
        $dashboard = static::getContainer()->get(StatistiqueDashboardService::class);

        $archive = $dashboard->figer($gn);
        $this->inscrire($gn);
        $this->inscrire($autre);

        static::assertSame(1, $dashboard->getKpis($gn)['joueurs']);
        static::assertFalse($archive->isApproximative());

        // Évolution : le GN figé et le GN calculé à la demande se lisent côte à côte
        $chiffres = $dashboard->tableauChiffres([$gn, $autre]);
        static::assertSame(\sprintf('%s (figé le %s)', $gn->getLabel(), date('d/m/Y')), $chiffres->entetes[1]);
        static::assertSame($autre->getLabel(), $chiffres->entetes[2]);
        static::assertSame([1, 1], \array_slice($chiffres->lignes[0], 1));

        // Figer à nouveau remplace l'archive
        $dashboard->figer($gn);
        static::assertSame(2, $dashboard->getKpis($gn)['joueurs']);
        static::assertSame(1, static::getContainer()->get(StatistiqueArchiveRepository::class)->count([]));
    }

    public function testUnAdministrateurFigeUnGnPasseSignaleCommeApproximatif(): void
    {
        $client = static::createClient();
        $gn = $this->gn('-1 month');
        $this->inscrire($gn);
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        $page = $client->request('GET', '/statistique/' . $gn->getId());
        $client->submit($page->selectButton('Figer les chiffres de ' . $gn->getLabel())->form());
        static::assertResponseRedirects('/statistique/' . $gn->getId());

        $client->followRedirect();
        static::assertSelectorTextContains('body', 'Figés après le GN, ils sont approximatifs.');
        static::assertSelectorTextContains('body', 'Figer à nouveau');

        $client->request('GET', '/statistique/export/chiffres.csv?gn[]=' . $gn->getId());
        static::assertStringContainsString('approximatif', (string) $client->getInternalResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rolesSansDroitDeFiger(): iterable
    {
        yield 'statistiques' => ['ROLE_STATISTIQUE'];
        yield 'organisation' => ['ROLE_ORGA'];
    }

    #[DataProvider('rolesSansDroitDeFiger')]
    public function testSeulUnAdministrateurPeutFiger(string $role): void
    {
        $client = static::createClient();
        $gn = $this->gn('+1 month');
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $client->request('GET', '/statistique/' . $gn->getId());
        static::assertResponseIsSuccessful();
        static::assertSelectorTextNotContains('body', 'Figer les chiffres de');

        $client->request('POST', '/statistique/' . $gn->getId() . '/figer');
        static::assertResponseRedirects('/access_denied');
        static::assertSame(0, static::getContainer()->get(StatistiqueArchiveRepository::class)->count([]));
    }

    public function testUneArchiveNOuvrePasLesChiffresClesALaZoneDeJeu(): void
    {
        $client = static::createClient();
        $gn = $this->gn('+1 month');
        $this->inscrire($gn);
        static::getContainer()->get(StatistiqueDashboardService::class)->figer($gn);
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        $client->request('GET', '/statistique/' . $gn->getId());
        static::assertResponseIsSuccessful();
        static::assertSelectorTextNotContains('body', 'état civil rempli');

        $client->request('GET', '/statistique/export/chiffres.csv?gn[]=' . $gn->getId());
        static::assertResponseRedirects('/access_denied');
    }

    public function testUnJetonInvalideNeFigeRien(): void
    {
        $client = static::createClient();
        $gn = $this->gn('+1 month');
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        $client->request('POST', '/statistique/' . $gn->getId() . '/figer', ['_token' => 'faux']);

        static::assertResponseRedirects('/access_denied');
        static::assertSame(0, static::getContainer()->get(StatistiqueArchiveRepository::class)->count([]));
    }

    private function gn(string $date): Gn
    {
        return GnFactory::createOne(['actif' => true, 'date_debut' => new \DateTime($date), 'date_fin' => new \DateTime($date)]);
    }

    private function inscrire(Gn $gn): void
    {
        ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::createOne()]);
    }
}
