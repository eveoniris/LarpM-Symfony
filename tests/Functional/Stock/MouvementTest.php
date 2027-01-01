<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Entity\StockObjet;
use App\Entity\User;
use App\Service\StockLocalisationService;
use App\Service\StockObjetService;
use App\Service\StockTransfertService;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Support\CompteStockTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Onglet « Mouvements » : transferts, créations et modifications, avec leurs filtres.
 */
#[Group('functional')]
final class MouvementTest extends WebTestCase
{
    use CompteStockTrait;

    private KernelBrowser $client;

    private User $camille;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $conteneur = static::getContainer();
        $em = $conteneur->get(EntityManagerInterface::class);
        $this->camille = UserFactory::createOne(['roles' => ['ROLE_STOCK_ADMIN'], 'etatCivil' => EtatCivilFactory::new(['prenom' => 'Camille', 'nom' => 'Durand'])]);
        $autre = $this->compteStock('RESPONSABLE:LON', ['username' => 'autre-compte']);
        $localisations = $conteneur->get(StockLocalisationService::class);
        $longere = $localisations->creer('Longère', 'LON');
        $village = $localisations->creer('Village', 'VFO');

        $objets = [];
        foreach (['LOG-LON-NA001' => 'Table', 'LOG-LON-NA002' => 'Ancien'] as $numero => $nom) {
            $objets[$nom] = $conteneur->get(StockObjetService::class)->creer([
                'numero' => $numero,
                'nom' => $nom,
                'nature' => 'HRP',
                'localisation' => $longere,
                'etat' => 'Bon état',
                'proprietaire' => 'Test',
                'nombre' => 5,
                'unite' => 'U',
                'empruntable' => true,
            ]);
        }
        $table = $objets['Table'];
        $conteneur->get(StockObjetService::class)->modifier($table, ['commentaire' => 'x']);
        $conteneur->get(StockTransfertService::class)->transferer($table, 5, $village, null, $this->camille, null, 'Rangé');

        $base = $em->getConnection();
        $base->executeStatement("UPDATE stock_historique SET date = '2026-03-01 23:30:00', utilisateur_id = ? WHERE action = 'Création'", [$autre->getId()]);
        $base->executeStatement("UPDATE stock_historique SET date = '2026-03-02 10:00:00', utilisateur_id = ? WHERE action = 'Modification'", [$autre->getId()]);
        $base->executeStatement("UPDATE stock_mouvement SET date_mouvement = '2026-03-03 10:00:00'");
        // Objet plus ancien que l'historique : seule sa date de création est connue.
        $base->executeStatement('DELETE FROM stock_historique WHERE objet_id = ?', [$objets['Ancien']->getId()]);
        $base->executeStatement("UPDATE stock_objet SET creation_date = '2026-01-15' WHERE id = ?", [$objets['Ancien']->getId()]);
        $em->clear();
    }

    /**
     * @param array<string, string> $filtres
     *
     * @return list<string>
     */
    private function lignes(array $filtres = []): array
    {
        $page = $this->client->request('GET', '/gestion-stock/mouvements' . ([] === $filtres ? '' : '?' . http_build_query(['form' => $filtres])));
        static::assertResponseIsSuccessful();

        return $page
            ->filter('#mouvements tbody tr')
            ->each(static fn ($ligne): string => implode(' | ', array_slice($ligne->filter('td')->each(static fn ($case): string => $case->text()), 0, 4)));
    }

    public function testJournalEtFiltres(): void
    {
        $this->client->loginUser($this->camille);
        $transfert = '03/03/2026 10:00 | Transfert | LOG-LON-NA001 — Table | Camille Durand';
        $modification = '02/03/2026 10:00 | Modification | LOG-LON-NA001 — Table | autre-compte';
        $creation = '01/03/2026 23:30 | Création | LOG-LON-NA001 — Table | autre-compte';
        $ancien = '15/01/2026 | Création | LOG-LON-NA002 — Ancien | —';

        static::assertSame([$transfert, $modification, $creation, $ancien], $this->lignes());
        static::assertSame([$transfert], $this->lignes(['type' => 'Transfert']));
        static::assertSame([$creation, $ancien], $this->lignes(['type' => 'Création']));
        static::assertSame([$modification], $this->lignes(['type' => 'Modification']));
        static::assertSame([$transfert], $this->lignes(['responsable' => (string) $this->camille->getId()]));
        static::assertSame([$modification, $creation], $this->lignes(['du' => '2026-03-01', 'au' => '2026-03-02']));
        static::assertSame([$creation], $this->lignes(['du' => '2026-03-01', 'au' => '2026-03-01']));
        static::assertSame([$ancien], $this->lignes(['q' => 'ancien']));
        static::assertSame([$creation], $this->lignes(['type' => 'Création', 'du' => '2026-02-01']));
        static::assertSame(['Aucun mouvement.'], $this->lignes(['q' => '%']));

        $noms = $this->client
            ->request('GET', '/gestion-stock/mouvements')
            ->filter('#form_responsable option')
            ->each(static fn ($option): string => $option->text());
        static::assertSame(['Tous', 'autre-compte', 'Camille Durand'], $noms);
    }

    public function testLesFiltresSontGardesDUnePageALAutre(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = $em->getRepository(StockObjet::class)->findOneBy(['nom' => 'Table'])?->getId();
        for ($i = 0; $i < 30; ++$i) {
            $em->getConnection()->executeStatement("INSERT INTO stock_historique (date, action, objet_id, utilisateur_id) VALUES ('2026-04-01 10:00:00', 'Modification', ?, ?)", [
                $id,
                $this->camille->getId(),
            ]);
        }
        $this->client->loginUser($this->camille);
        static::assertCount(25, $this->lignes(['type' => 'Modification']));
        $suivante = $this->client
            ->getCrawler()
            ->filter('a')
            ->reduce(static fn ($lien): bool => str_contains((string) $lien->attr('href'), 'page=2'))
            ->first();
        $page = $this->client->click($suivante->link());
        static::assertCount(6, $page->filter('#mouvements tbody tr'));
    }

    public function testLOngletEstReserveALaLogistique(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        static::assertCount(0, $this->client->request('GET', '/gestion-stock')->filter('a[href="/gestion-stock/mouvements"]'));
        $this->client->request('GET', '/gestion-stock/mouvements');
        static::assertResponseRedirects('/access_denied');

        $this->client->loginUser($this->compteStock('RESPONSABLE:LON'));
        static::assertCount(1, $this->client->request('GET', '/gestion-stock')->filter('nav a[href="/gestion-stock/mouvements"]'));
        static::assertCount(4, $this->lignes());
    }
}
