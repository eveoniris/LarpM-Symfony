<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Entity\StockHistorique;
use App\Entity\StockObjet;
use App\Entity\User;
use App\Repository\StockLocalisationRepository;
use App\Repository\StockObjetRepository;
use App\Repository\StockRangementRepository;
use App\Service\StockCsvExportService;
use App\Service\StockLocalisationService;
use App\Service\StockObjetService;
use App\Service\StockRangementService;
use App\Service\StockTagService;
use App\Tests\Support\CompteStockTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Onglet « Import / export » de la gestion du stock.
 */
#[Group('functional')]
final class ImportExportCsvTest extends WebTestCase
{
    use CompteStockTrait;

    private const string PAGE = '/gestion-stock/import-export';

    private KernelBrowser $client;

    private User $admin;

    /** @var list<string> */
    private array $temporaires = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->admin = $this->compteStock('ROLE_STOCK_ADMIN');
        $this->client->loginUser($this->admin);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->temporaires);
        parent::tearDown();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function service(string $classe): object
    {
        $service = static::getContainer()->get($classe);
        static::assertInstanceOf($classe, $service);

        return $service;
    }

    /** Deux lieux, un rangement décrit, deux étiquettes et un objet complet. */
    private function inventaire(): StockObjet
    {
        $longere = $this->service(StockLocalisationService::class)->creer('Longère', 'LON', "Grange ; à droite\n« fond »");
        $this->service(StockLocalisationService::class)->creer('Village', 'VFO');
        $rangement = $this->service(StockRangementRepository::class)->findOneByCodeEtLocalisation('LB', $longere);
        static::assertNotNull($rangement);
        $this->service(StockRangementService::class)->modifier($rangement, 'LB', 'Caisse', 'Rouge', 'Près de la porte', true, $longere, $this->admin);
        $audio = $this->service(StockTagService::class)->creer('Éclairage', null, true, 'Logistique');
        $autre = $this->service(StockTagService::class)->creer('Éclairage', null, true, 'Décor');

        return $this->service(StockObjetService::class)->creer([
            'numero' => 'LOG-LON-LB001',
            'nom' => 'Lampe "tempête"; grande',
            'nature' => 'RP',
            'description' => "=1+1\nDeuxième ligne",
            'localisation' => $longere,
            'rangement' => $rangement,
            'etat' => 'Abîmé réparable',
            'proprietaire' => 'Eveoniris',
            'nombre' => 3,
            'unite' => 'U',
            'empruntable' => true,
            'lastStock' => new \DateTimeImmutable('2026-12-25'),
            'largeur' => '12.5',
            'masse' => '1.250',
            'couleur' => 'Doré',
            'typeAchat' => 'Occasion',
            'dureeGarantie' => 24,
            'prixAchat' => '19.90',
            'responsableAchat' => 'Jean Dupont',
        ], [(int) $audio->getId(), (int) $autre->getId()]);
    }

    private function exporter(string $type): string
    {
        $this->client->request('GET', self::PAGE . '/' . $type . '.csv');
        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');

        return (string) $this->client->getResponse()->getContent();
    }

    private function verifier(string ...$contenus): Crawler
    {
        $chemins = [];
        foreach ($contenus as $contenu) {
            $chemin = sys_get_temp_dir() . '/stock-' . bin2hex(random_bytes(6)) . '.csv';
            file_put_contents($chemin, $contenu);
            $this->temporaires[] = $chemins[] = $chemin;
        }
        $page = $this->client->request('GET', self::PAGE);
        $jeton = $page->filter('#csv-verifier input[name=_token]')->attr('value');

        return $this->client->request(
            'POST',
            self::PAGE,
            ['_token' => $jeton],
            ['fichiers' => array_map(static fn (string $c): array => ['name' => basename($c), 'type' => 'text/csv', 'tmp_name' => $c, 'error' => 0, 'size' => filesize($c)], $chemins)],
        );
    }

    private function confirmer(Crawler $page): string
    {
        $this->client->submit($page->filter('#csv-confirmer')->form());
        static::assertResponseRedirects(self::PAGE);

        return $this->client->followRedirect()->filter('body')->text();
    }

    private function vider(): void
    {
        $connexion = $this->service(EntityManagerInterface::class)->getConnection();
        foreach (['stock_historique', 'stock_objet_stock_tag', 'stock_objet', 'stock_tag', 'stock_rangement', 'stock_localisation'] as $table) {
            $connexion->executeStatement('DELETE FROM ' . $table);
        }
        $this->service(EntityManagerInterface::class)->clear();
    }

    #[TestWith(['ROLE_STOCK_ADMIN', true])]
    #[TestWith(['RESPONSABLE:LON', false])]
    #[TestWith(['ROLE_SCENARISTE', false])]
    #[TestWith(['ROLE_STOCK', false])]
    public function testReserveAuxAdministrateursDuStock(string $role, bool $autorise): void
    {
        $this->service(StockLocalisationService::class)->creer('Longère', 'LON');
        $this->client->loginUser($this->compteStock($role));

        foreach (['', '/objets', '/localisations.csv', '/rangements.csv', '/etiquettes.csv', '/objets.csv'] as $suite) {
            $this->client->request('GET', self::PAGE . $suite);
            $autorise ? static::assertResponseIsSuccessful() : static::assertResponseRedirects('/access_denied');
        }
        $this->client->request('POST', self::PAGE);
        static::assertResponseRedirects($autorise ? self::PAGE : '/access_denied');

        if ('ROLE_STOCK' !== $role) {
            $page = $this->client->request('GET', '/gestion-stock');
            static::assertSame($autorise, str_contains($page->filter('.gs')->text(), 'Import / export'));
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testUnExportSeReimporteSansRienChanger(bool $beta): void
    {
        $this->admin->setUiBeta($beta);
        $this->service(EntityManagerInterface::class)->flush();
        $this->inventaire();

        $objets = $this->exporter('objets');
        static::assertStringContainsString("\"'=1+1\n", $objets);
        $page = $this->verifier($objets, $this->exporter('etiquettes'), $this->exporter('rangements'), $this->exporter('localisations'));

        static::assertResponseIsSuccessful();
        static::assertStringContainsString('Rien à importer', $page->filter('#csv-bilan')->text());
        static::assertCount(0, $page->filter('#csv-confirmer'));
        static::assertSame(1, $this->service(EntityManagerInterface::class)->getRepository(StockHistorique::class)->count([]));
    }

    public function testRecreeToutLeStockAPartirDesTroisFichiers(): void
    {
        $this->inventaire();
        $exports = array_map($this->exporter(...), ['objets', 'etiquettes', 'rangements', 'localisations']);
        $this->vider();

        $page = $this->verifier(...$exports);
        static::assertStringContainsString('Vérification réussie', $page->filter('#csv-bilan')->text());
        static::assertSame(0, $this->service(StockLocalisationRepository::class)->count([]));
        static::assertSame(0, $this->service(StockObjetRepository::class)->count([]));

        static::assertStringContainsString('Import des objets : 1 création(s)', $this->confirmer($page));
        static::assertSame($exports, array_map($this->exporter(...), ['objets', 'etiquettes', 'rangements', 'localisations']));
        $objet = $this->service(StockObjetRepository::class)->findOneBy(['numero' => 'LOG-LON-LB001']);
        static::assertSame("=1+1\nDeuxième ligne", $objet?->getDescription());
        static::assertSame('12.5', $objet->getLargeur());
        static::assertCount(2, $objet->getTags());
    }

    public function testModifieSeulementLesColonnesPresentes(): void
    {
        $id = $this->inventaire()->getId();

        $page = $this->verifier("Numéro;Quantité;Couleur;Statut;Colonne à moi\nlog-lon-lb001;5;;hors stock;x\n");
        static::assertStringContainsString('Colonnes ignorées, car inconnues : Colonne à moi', $page->filter('.gs')->text());
        static::assertStringContainsString('Statut, Quantité, Couleur', $page->filter('.gs')->text());
        $this->confirmer($page);

        $this->service(EntityManagerInterface::class)->clear();
        $objet = $this->service(StockObjetRepository::class)->find($id);
        static::assertSame([5, null, 'Hors stock', 'Abîmé réparable', 'LOG-LON-LB001'], [
            $objet?->getNombre(),
            $objet?->getCouleur(),
            $objet?->getStatut(),
            $objet?->getEtat(),
            $objet?->getNumero(),
        ]);
    }

    public function testImporteLesEtiquettes(): void
    {
        $this->inventaire();

        $page = $this->verifier(
            "Famille;Nom;Description;Active\nLogistique;éclairage;Lampes;non\nDÉCOR;Éclairage;;oui\n;Sans famille;;\nArmement;Épée;;oui\n",
            "Numéro;Étiquettes\nLOG-LON-LB001;Armement : Épée | Sans famille\n",
        );
        static::assertStringContainsString('2 création(s), 1 modification(s), 1 ligne(s) inchangée(s)', $page->filter('.gs')->text());
        $this->confirmer($page);

        static::assertStringContainsString("Logistique;Éclairage;Lampes;non\n", $this->exporter('etiquettes'));
        static::assertStringContainsString(';"Armement : Épée | Sans famille";', $this->exporter('objets'));

        $page = $this->verifier("Famille;Nom;Active\nArmement;;oui\nArmement;Épée;peut-être\n");
        static::assertStringContainsString('Nom : cette cellule est obligatoire', $page->filter('.gs-csv-erreurs')->text());
        static::assertStringContainsString('écrivez oui ou non', $page->filter('.gs-csv-erreurs')->text());
    }

    public function testUneErreurAnnuleTout(): void
    {
        $this->inventaire();

        $page = $this->verifier(
            "Code;Nom\nNEUF;Nouveau lieu\n",
            "Numéro;Nom;Nature;Localisation;État;Propriétaire;Quantité;Unité;Date d’achat;Étiquettes\n"
            . "OBJ-1;Épée;RP;NEUF;Bon état;Eveoniris;1;U;31/02/2026;\n"
            . "OBJ-2;Épée;RP;NEUF;Cassé;Eveoniris;1;U;;\n"
            . "OBJ-3;Épée;RP;AILLEURS;Bon état;Eveoniris;1;U;;\n"
            . "OBJ-4;Épée;RP;NEUF;Bon état;Eveoniris;1;U;;Éclairage\n"
            . "OBJ-5;Épée;RP;NEUF;Bon état;Eveoniris;1;U;;Décor : Éclairage\n"
            . "obj-5;Épée;RP;NEUF;Bon état;Eveoniris;1;U;;\n"
            . "LOG-LON-LB001;Lampe;RP;NEUF;Bon état;Eveoniris;1;U;;\n",
        );

        static::assertStringContainsString('6 erreur(s)', $page->filter('#csv-bilan')->text());
        static::assertCount(0, $page->filter('#csv-confirmer'));
        $erreurs = $page->filter('.gs-csv-erreurs')->text();
        $attendues = [
            '« 31/02/2026 » n’est pas une date valide',
            '« Cassé » n’est pas accepté',
            'La localisation « AILLEURS » n’existe pas',
            'écrivez « Famille : Nom »',
            'Déjà présent à la ligne 6',
            'un import ne déplace pas un objet existant',
        ];
        foreach ($attendues as $message) {
            static::assertStringContainsString($message, $erreurs);
        }
        static::assertSame(2, $this->service(StockLocalisationRepository::class)->count([]));
        static::assertSame(1, $this->service(StockObjetRepository::class)->count([]));
    }

    public function testLaConfirmationEstRecontrolee(): void
    {
        $page = $this->verifier("Code;Nom\nNEUF;Nouveau lieu\n");
        $formulaire = $page->filter('#csv-confirmer')->form();
        $formulaire['donnees'] = (string) json_encode([['nom' => 'x.csv', 'contenu' => base64_encode("Code;Nom\nNEUF;Nouveau lieu\nA B;Espace\n")]]);
        $page = $this->client->submit($formulaire);

        static::assertStringContainsString('1 erreur(s)', $page->filter('#csv-bilan')->text());
        static::assertSame(0, $this->service(StockLocalisationRepository::class)->count([]));
    }

    public function testAccepteUnFichierExcelWindowsEtRefuseUnClasseur(): void
    {
        $windows = (string) mb_convert_encoding("Code,Nom,Actif\r\nlon,Longère,VRAI\r\n,,\r\n", 'Windows-1252', 'UTF-8');
        $this->confirmer($this->verifier($windows));
        static::assertSame('Longère', $this->service(StockLocalisationRepository::class)->findOneByCode('LON')?->getNom());

        foreach (["PK\x03\x04\0\0", '', "Prénom;Ville\nA;B\n"] as $contenu) {
            $page = $this->verifier($contenu);
            static::assertStringContainsString('1 erreur(s)', $page->filter('#csv-bilan')->text());
        }
    }

    public function testLExportVideDonneLesColonnes(): void
    {
        static::assertSame("\xEF\xBB\xBFCode;Nom;Description;Actif\n", $this->exporter('localisations'));
        static::assertStringStartsWith("\xEF\xBB\xBFNuméro;Nom;Nature;", $this->exporter('objets'));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testExporteLesObjetsDesLocalisationsCochees(bool $beta): void
    {
        $this->admin->setUiBeta($beta);
        $this->service(EntityManagerInterface::class)->flush();
        $this->inventaire();
        $village = $this->service(StockLocalisationRepository::class)->findOneByCode('VFO');
        $autre = ['numero' => 'OBJ-VFO-001', 'nom' => 'Banc', 'nature' => 'RP', 'localisation' => $village, 'etat' => 'Bon état', 'proprietaire' => 'Eveoniris', 'nombre' => 1, 'unite' => 'U'];
        $this->service(StockObjetService::class)->creer($autre);
        $this->service(StockLocalisationService::class)->creer('Vide', 'VIDE');

        $page = $this->client->click($this->client->request('GET', self::PAGE)->selectLink('Objets…')->link());
        static::assertStringContainsString('LON — Longère (1)', $page->filter('#csv-selection')->text());
        static::assertStringContainsString('VIDE — Vide (0)', $page->filter('#csv-selection')->text());

        $exporter = function (string ...$codes) use ($page): string {
            $ids = array_map(fn (string $c): ?int => $this->service(StockLocalisationRepository::class)->findOneByCode($c)?->getId(), $codes);
            $this->client->request('GET', $page->filter('#csv-selection')->form()->getUri(), ['localisations' => $ids]);

            return (string) $this->client->getResponse()->getContent();
        };
        $seul = $exporter('VFO');
        static::assertStringContainsString('OBJ-VFO-001', $seul);
        static::assertStringNotContainsString('LOG-LON-LB001', $seul);
        static::assertStringContainsString('stock-objets-VFO-', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        static::assertSame($this->exporter('objets'), $exporter('LON', 'VFO', 'VIDE'));
        static::assertCount(2, explode("\n", $exporter('VIDE')));

        $exporter();
        static::assertResponseRedirects(self::PAGE . '/objets');
        static::assertStringContainsString('Cochez au moins une localisation', $this->client->followRedirect()->filter('body')->text());
    }

    public function testUnRefusDeLExportInconnu(): void
    {
        $this->client->request('GET', self::PAGE . '/dossiers.csv');
        static::assertResponseStatusCodeSame(404);

        $this->expectException(\InvalidArgumentException::class);
        $this->service(StockCsvExportService::class)->exporter('dossiers');
    }
}
