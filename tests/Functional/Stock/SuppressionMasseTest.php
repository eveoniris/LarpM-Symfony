<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Entity\StockEmprunt;
use App\Entity\StockHistorique;
use App\Entity\StockLocalisation;
use App\Entity\StockMouvement;
use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\StockPanierObjet;
use App\Entity\StockRangement;
use App\Entity\StockTag;
use App\Entity\User;
use App\Service\StockDossierService;
use App\Service\StockLocalisationService;
use App\Service\StockObjetService;
use App\Service\StockPanierService;
use App\Service\StockRangementService;
use App\Service\StockSauvegardeService;
use App\Service\StockTagService;
use App\Service\StockTransfertService;
use App\Tests\Support\CompteStockTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Suppression en masse : par localisation (onglet « Import / export ») ou par cases cochées (onglet « Objets »).
 */
#[Group('functional')]
final class SuppressionMasseTest extends WebTestCase
{
    use CompteStockTrait;

    private const string BASE = '/gestion-stock/suppression';

    private KernelBrowser $client;

    private User $admin;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->admin = $this->compteStock('ROLE_STOCK_ADMIN');
        $this->client->loginUser($this->admin);
        $this->nettoyer();
    }

    protected function tearDown(): void
    {
        $this->nettoyer();
        parent::tearDown();
    }

    private function nettoyer(): void
    {
        foreach (['stock.sauvegardes_dir', 'stock.upload_dir'] as $parametre) {
            (new Filesystem())->remove($this->dossier($parametre));
        }
    }

    private function dossier(string $parametre): string
    {
        $dossier = static::getContainer()->getParameter($parametre);
        static::assertIsString($dossier);

        return $dossier;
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

    private function em(): EntityManagerInterface
    {
        return $this->service(EntityManagerInterface::class);
    }

    private function lieu(string $code): StockLocalisation
    {
        return $this->service(StockLocalisationService::class)->creer('Lieu ' . $code, $code);
    }

    private function objet(string $numero, StockLocalisation $lieu): StockObjet
    {
        return $this->service(StockObjetService::class)->creer([
            'numero' => $numero,
            'nom' => 'Objet ' . $numero,
            'nature' => 'RP',
            'localisation' => $lieu,
            'etat' => 'Bon état',
            'proprietaire' => 'Eveoniris',
            'nombre' => 4,
            'unite' => 'U',
            'empruntable' => true,
        ]);
    }

    /** @return list<string> */
    private function numeros(): array
    {
        return array_column($this->em()->createQuery('SELECT o.numero FROM ' . StockObjet::class . ' o ORDER BY o.numero')->getArrayResult(), 'numero');
    }

    /** @param class-string $classe */
    private function nombre(string $classe): int
    {
        return $this->em()->getRepository($classe)->count([]);
    }

    /** @param list<int|null> $ids */
    private function choisirLieux(array $ids, string $quoi = 'objets'): Crawler
    {
        $page = $this->client->request('GET', self::BASE);
        $jeton = $page->filter('#gs-suppr-choix input[name=_token]')->attr('value');
        $this->client->request('POST', self::BASE . '/preparer', ['_token' => $jeton, 'localisations' => $ids, 'quoi' => $quoi]);
        static::assertResponseRedirects(self::BASE . '/resume');

        return $this->client->followRedirect();
    }

    private function accepter(Crawler $resume): Crawler
    {
        $this->client->submit($resume->filter('#gs-suppr-accepter')->form());
        static::assertResponseRedirects(self::BASE . '/mots');

        return $this->client->followRedirect();
    }

    private function recopier(Crawler $page, ?string $mots = null): Crawler
    {
        $this->client->submit($page->filter('#gs-suppr-executer')->form(['mots' => $mots ?? $page->filter('#gs-suppr-mots')->text()]));

        return $this->client->followRedirect();
    }

    #[TestWith(['RESPONSABLE:LON'])]
    #[TestWith(['ROLE_SCENARISTE'])]
    #[TestWith(['ROLE_STOCK'])]
    public function testReserveAuxAdministrateursDuStock(string $role): void
    {
        $this->objet('A-1', $this->lieu('LON'));
        $this->client->loginUser($this->compteStock($role));

        foreach (['', '/resume', '/mots', '/sauvegardes/stock_2027-01-02_101010_abcdef.zip'] as $suite) {
            $this->client->request('GET', self::BASE . $suite);
            static::assertResponseRedirects('/access_denied');
        }
        $this->client->request('GET', '/gestion-stock/import-export/sauvegarde-complete.zip');
        static::assertResponseRedirects('/access_denied');
        foreach (['/preparer', '/resume', '/mots', '/annuler'] as $suite) {
            $this->client->request('POST', self::BASE . $suite, ['objets' => [1]]);
            static::assertResponseRedirects('/access_denied');
        }
        if ('ROLE_STOCK' !== $role) {
            static::assertCount(0, $this->client->request('GET', '/gestion-stock/objets')->filter('#gs-selection, input[name="objets[]"]'));
            static::assertCount(0, $this->client->request('GET', '/gestion-stock/etiquettes')->filter('#gs-selection, input[name="etiquettes[]"]'));
        }
        static::assertSame(['A-1'], $this->numeros());
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testSupprimeLesObjetsDesLocalisationsCochees(bool $beta): void
    {
        $this->admin->setUiBeta($beta);
        $this->em()->flush();
        $longere = $this->lieu('LON');
        $village = $this->lieu('VFO');
        $this->objet('A-1', $longere);
        $this->objet('A-2', $longere);
        $this->objet('B-1', $village);
        $rangements = $this->nombre(StockRangement::class);

        $resume = $this->choisirLieux([$longere->getId()]);
        static::assertStringContainsString('2 objet(s)', $resume->filter('#gs-suppr-resume')->text());
        $mots = $this->accepter($resume);
        static::assertCount(3, explode(' ', $mots->filter('#gs-suppr-mots')->text()));
        static::assertSame(['A-1', 'A-2', 'B-1'], $this->numeros());

        static::assertStringContainsString('Supprimé : 2 objet(s)', $this->recopier($mots)->filter('body')->text());
        static::assertSame(['B-1'], $this->numeros());
        static::assertSame([2, $rangements, 1], [$this->nombre(StockLocalisation::class), $this->nombre(StockRangement::class), $this->nombre(StockHistorique::class)]);

        // La sauvegarde se télécharge et contient les objets supprimés
        $page = $this->client->request('GET', '/gestion-stock/import-export');
        $this->client->click($page->filter('#gs-sauvegardes a')->link());
        static::assertResponseIsSuccessful();
        $sauvegardes = $this->service(StockSauvegardeService::class)->lister();
        static::assertCount(1, $sauvegardes);
        $zip = new \ZipArchive();
        static::assertTrue($zip->open((string) $this->service(StockSauvegardeService::class)->chemin($sauvegardes[0]['nom'])));
        static::assertSame(6, $zip->numFiles);
        static::assertStringContainsString('A-2;"Objet A-2"', (string) $zip->getFromName('objets.csv'));
        static::assertStringContainsString('VFO;"Lieu VFO"', (string) $zip->getFromName('localisations.csv'));
        $zip->close();

        // Le choix ne peut pas servir une seconde fois
        $this->client->request('GET', self::BASE . '/mots');
        static::assertResponseRedirects(self::BASE);
    }

    public function testDeMauvaisMotsNeSupprimentRien(): void
    {
        $longere = $this->lieu('LON');
        $this->objet('A-1', $longere);

        $page = $this->accepter($this->choisirLieux([$longere->getId()]));
        $anciens = $page->filter('#gs-suppr-mots')->text();
        $page = $this->recopier($page, 'un deux trois');
        static::assertStringContainsString('ne correspondent pas', $page->filter('body')->text());
        static::assertNotSame($anciens, $page->filter('#gs-suppr-mots')->text());
        static::assertSame(['A-1'], $this->numeros());
        static::assertSame([], $this->service(StockSauvegardeService::class)->lister());

        // Majuscules et espaces en trop sont acceptés
        $this->recopier($page, '  ' . mb_strtoupper(str_replace(' ', '   ', $page->filter('#gs-suppr-mots')->text())) . ' ');
        static::assertSame([], $this->numeros());
    }

    public function testLesDeuxConfirmationsSontObligatoires(): void
    {
        $longere = $this->lieu('LON');
        $this->objet('A-1', $longere);
        $resume = $this->choisirLieux([$longere->getId()]);
        $jeton = $resume->filter('#gs-suppr-accepter input[name=_token]')->attr('value');

        foreach (['', 'abeille armure balade'] as $mots) {
            $this->client->request('POST', self::BASE . '/mots', ['_token' => $jeton, 'mots' => $mots]);
            static::assertResponseRedirects(self::BASE);
        }
        $this->client->request('POST', self::BASE . '/mots', ['mots' => '']);
        static::assertResponseRedirects('/access_denied');

        $this->client->submit(
            $this->client
                ->request('GET', self::BASE . '/resume')
                ->filter('#gs-suppr-annuler')
                ->form(),
        );
        static::assertStringContainsString('Suppression annulée', $this->client->followRedirect()->filter('body')->text());
        $this->client->request('GET', self::BASE . '/resume');
        static::assertResponseRedirects(self::BASE);
        static::assertSame(['A-1'], $this->numeros());
    }

    public function testConserveLesObjetsDesDossiersEtDesDemandes(): void
    {
        $longere = $this->lieu('LON');
        $objets = array_map(fn (string $n): StockObjet => $this->objet($n, $longere), ['A-1', 'A-2', 'A-3', 'A-4']);
        $emprunt = (new StockEmprunt())
            ->setNomEmprunteur('Jeanne')
            ->setTelephone('0102030405')
            ->setRaisonEmprunt('Test')
            ->setLieuUtilisation('Ici')
            ->setNumeroDossier('EMP-2027-01-900')
            ->setMontantCaution('0.00')
            ->setDateEmprunt(new \DateTimeImmutable('today'))
            ->setDateRetourPrevue(new \DateTimeImmutable('+1 month'));
        $this->service(StockDossierService::class)->creerDossier($emprunt, $this->admin, [['objet' => $objets[0], 'quantite' => 1]]);
        $this->service(StockPanierService::class)->ajouter($this->admin, $objets[1], 1)->getPanier()?->setStatut(StockPanier::STATUT_REFUSE);
        $this->em()->flush();
        $this->service(StockPanierService::class)->ajouter($this->admin, $objets[2], 1);

        $resume = $this->choisirLieux([$longere->getId()], 'tout');
        $conserves = $resume->filter('#gs-suppr-conserves')->text();
        static::assertStringContainsString('Suppression impossible pour 2 objet(s)', $resume->filter('#gs-suppr-interdit')->text());
        static::assertStringContainsString('A-1 — Objet A-1 : présent dans un dossier d’emprunt', $conserves);
        static::assertStringContainsString('A-2 — Objet A-2 : présent dans une demande d’emprunt', $conserves);
        static::assertStringContainsString('Localisation LON et ses rangements : 2 objet(s) y restent', $conserves);
        static::assertStringContainsString('1 ligne(s) dans des paniers en préparation', $resume->filter('#gs-suppr-resume')->text());

        static::assertStringContainsString('Conservé, car encore utilisé : 2 objet(s), 1 localisation(s)', $this->recopier($this->accepter($resume))->filter('body')->text());
        static::assertSame(['A-1', 'A-2'], $this->numeros());
        static::assertSame([1, 1], [$this->nombre(StockLocalisation::class), $this->nombre(StockPanierObjet::class)]);

        // Il ne reste que des objets empruntés : l'avertissement s'affiche, sans bouton pour continuer
        $resume = $this->choisirLieux([$longere->getId()]);
        static::assertCount(1, $resume->filter('#gs-suppr-interdit'));
        static::assertCount(0, $resume->filter('#gs-suppr-resume, #gs-suppr-accepter .lm-btn--danger'));
    }

    public function testSupprimeAussiLesRangementsEtLesLocalisations(): void
    {
        $longere = $this->lieu('LON');
        $village = $this->lieu('VFO');
        $autre = $this->lieu('PRO');
        $rangement = $this->em()->getRepository(StockRangement::class)->findOneBy(['localisation' => $longere, 'code' => 'LB']);
        static::assertNotNull($rangement);
        $this->service(StockRangementService::class)->modifier($rangement, 'LB', 'Caisse', 'Rouge', null, true, $longere, $this->admin);
        $this->compteStock('RESPONSABLE:LON');
        $deplace = $this->objet('A-1', $longere);
        $this->service(StockTransfertService::class)->transferer($deplace, 4, $village, null, $this->admin);
        $garde = $this->objet('B-1', $village);
        $this->service(StockTransfertService::class)->transferer($garde, 4, $autre, null, $this->admin);
        $this->objet('A-2', $longere);

        // A-1 est parti au village : la Longère et le village partent ensemble, sauf que B-1 a un mouvement depuis le village
        $resume = $this->choisirLieux([$longere->getId(), $village->getId()], 'tout');
        static::assertStringContainsString('Localisation VFO et ses rangements : 1 mouvement(s) d’autres objets', $resume->filter('#gs-suppr-conserves')->text());
        static::assertStringContainsString('1 mouvement(s) de ces objets', $resume->filter('#gs-suppr-resume')->text());
        $this->recopier($this->accepter($resume));

        static::assertSame(['B-1'], $this->numeros());
        static::assertSame(1, $this->nombre(StockMouvement::class));
        $codes = array_column($this->em()->createQuery('SELECT l.code FROM ' . StockLocalisation::class . ' l ORDER BY l.code')->getArrayResult(), 'code');
        static::assertSame(['PRO', 'VFO'], $codes);
        static::assertSame(0, $this->em()->getRepository(StockRangement::class)->count(['code' => 'LB']));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testSupprimeLesObjetsCochesDansLaListe(bool $beta): void
    {
        $this->admin->setUiBeta($beta);
        $longere = $this->lieu('LON');
        [$un, $deux] = [$this->objet('A-1', $longere), $this->objet('A-2', $longere)];
        $this->objet('A-3', $longere);
        // Une photo partagée est gardée tant qu'une fiche l'utilise
        $seule = str_repeat('a', 32) . '.png';
        $partagee = str_repeat('b', 32) . '.png';
        foreach ([$seule, $partagee] as $photo) {
            (new Filesystem())->dumpFile($this->dossier('stock.upload_dir') . '/' . $photo, 'image');
        }
        $un->setPhoto($seule);
        $deux->setPhoto($partagee);
        $this->em()->getRepository(StockObjet::class)->findOneBy(['numero' => 'A-3'])?->setPhoto($partagee);
        $this->em()->flush();

        $liste = $this->client->request('GET', '/gestion-stock/objets');
        static::assertCount(3, $liste->filter('input[name="objets[]"][form=gs-selection]'));
        $jeton = $liste->filter('#gs-selection input[name=_token]')->attr('value');
        $this->client->request('POST', self::BASE . '/preparer', ['_token' => $jeton, 'origine' => 'objets', 'objets' => [$un->getId(), $deux->getId()]]);
        $fin = $this->recopier($this->accepter($this->client->followRedirect()));

        static::assertStringEndsWith('/gestion-stock/objets', $this->client->getRequest()->getUri());
        static::assertStringContainsString('Supprimé : 2 objet(s)', $fin->filter('body')->text());
        static::assertSame(['A-3'], $this->numeros());
        static::assertFileDoesNotExist($this->dossier('stock.upload_dir') . '/' . $seule);
        static::assertFileExists($this->dossier('stock.upload_dir') . '/' . $partagee);
        $zip = new \ZipArchive();
        $zip->open((string) $this->service(StockSauvegardeService::class)->chemin($this->service(StockSauvegardeService::class)->lister()[0]['nom']));
        static::assertSame('image', $zip->getFromName(sprintf('photos/A-1_%d.png', $un->getId())));
        $zip->close();

        $this->client->request('POST', self::BASE . '/preparer', ['_token' => $jeton, 'origine' => 'objets']);
        static::assertStringContainsString('Cochez au moins un objet', $this->client->followRedirect()->filter('body')->text());
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testSupprimeLesEtiquettesCochees(bool $beta): void
    {
        $this->admin->setUiBeta($beta);
        $libre = $this->service(StockTagService::class)->creer('Libre', null, true, 'Décoration');
        $seconde = $this->service(StockTagService::class)->creer('Seconde');
        $utilisee = $this->service(StockTagService::class)->creer('Utilisée');
        $autre = $this->service(StockTagService::class)->creer('Autre');
        $this->service(StockObjetService::class)->modifier($this->objet('A-1', $this->lieu('LON')), [], [(int) $utilisee->getId()]);

        $liste = $this->client->request('GET', '/gestion-stock/etiquettes');
        static::assertCount(4, $liste->filter('input[name="etiquettes[]"][form=gs-selection]'));
        $jeton = $liste->filter('#gs-selection input[name=_token]')->attr('value');
        $ids = [$libre->getId(), $seconde->getId(), $utilisee->getId()];
        $this->client->request('POST', self::BASE . '/preparer', ['_token' => $jeton, 'origine' => 'etiquettes', 'etiquettes' => $ids]);
        $resume = $this->client->followRedirect();
        static::assertStringContainsString('L’étiquette Libre (Décoration)', $resume->filter('#gs-suppr-resume')->text());
        static::assertStringContainsString('Étiquette Utilisée : utilisée par 1 objet(s)', $resume->filter('#gs-suppr-conserves')->text());

        $fin = $this->recopier($this->accepter($resume));
        static::assertStringEndsWith('/gestion-stock/etiquettes', $this->client->getRequest()->getUri());
        static::assertStringContainsString('Supprimé : 2 étiquette(s)', $fin->filter('body')->text());
        $noms = array_column($this->em()->createQuery('SELECT t.nom FROM ' . StockTag::class . ' t ORDER BY t.nom')->getArrayResult(), 'nom');
        static::assertSame([$autre->getNom(), 'Utilisée'], $noms);
        static::assertSame(['A-1'], $this->numeros());

        $this->client->request('POST', self::BASE . '/preparer', ['_token' => $jeton, 'origine' => 'etiquettes']);
        static::assertResponseRedirects('/gestion-stock/etiquettes');
    }

    public function testLesSauvegardesSEffacentApresSixMois(): void
    {
        $dossier = $this->dossier('stock.sauvegardes_dir');
        $creee = new \DateTimeImmutable('-5 months');
        $nom = static fn (\DateTimeImmutable $d): string => 'stock_' . $d->format('Y-m-d_His') . '_abcdef.zip';
        $ancienne = $nom(new \DateTimeImmutable('-7 months'));
        $recente = $nom($creee);
        foreach ([$ancienne, $recente, 'autre.zip'] as $fichier) {
            (new Filesystem())->dumpFile($dossier . '/' . $fichier, 'x');
        }

        $commande = new CommandTester((new Application(static::bootKernel()))->find('app:stock:purger-sauvegardes'));
        $commande->execute([]);
        static::assertStringContainsString('SIMULATION', $commande->getDisplay());
        static::assertFileExists($dossier . '/' . $ancienne);
        $commande->execute(['--apply' => true]);
        static::assertFileDoesNotExist($dossier . '/' . $ancienne);
        static::assertFileExists($dossier . '/' . $recente);
        static::assertFileExists($dossier . '/autre.zip');

        // La page efface aussi, et affiche les deux dates
        (new Filesystem())->dumpFile($dossier . '/' . $ancienne, 'x');
        static::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->client->loginUser($this->compteStock('ROLE_STOCK_ADMIN'));
        $tableau = $this->client->request('GET', '/gestion-stock/import-export')->filter('#gs-sauvegardes');
        static::assertFileDoesNotExist($dossier . '/' . $ancienne);
        $cellules = $tableau->filter('tbody td')->each(static fn (Crawler $c): string => $c->text());
        static::assertSame([$creee->format('d/m/Y à H:i'), $creee->modify('+6 months')->format('d/m/Y')], \array_slice($cellules, 0, 2));
    }

    public function testSauvegardeCompleteTelechargee(): void
    {
        $longere = $this->lieu('LON');
        $objet = $this->objet('A-1', $longere);
        $photo = str_repeat('c', 32) . '.png';
        (new Filesystem())->dumpFile($this->dossier('stock.upload_dir') . '/' . $photo, 'image');
        $objet->setPhoto($photo);
        $this->service(StockTagService::class)->creer('Libre', null, true, 'Décoration');
        $this->service(StockPanierService::class)->ajouter($this->admin, $objet, 1)->getPanier()?->setNomEmprunteur('Jeanne Martin')->setTelephone('+33102030405');
        $this->em()->flush();

        $page = $this->client->request('GET', '/gestion-stock/import-export');
        static::assertSame(['Importer', 'Exporter', 'Supprimer', 'Sauvegarder'], $page->filter('.gs .lm-card-title')->each(static fn (Crawler $t): string => $t->text()));
        $this->client->click($page->selectLink('Sauvegarder en local la totalité de la gestion de stock')->link());
        static::assertResponseIsSuccessful();
        static::assertStringContainsString('gestion-stock-complet-', (string) $this->client->getResponse()->headers->get('Content-Disposition'));

        $chemin = $this->service(StockSauvegardeService::class)->completeTemporaire();
        $zip = new \ZipArchive();
        static::assertTrue($zip->open($chemin));
        $tables = $this->em()->getConnection()->fetchFirstColumn("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'stock\\_%'");
        static::assertGreaterThanOrEqual(14, \count($tables));
        foreach ($tables as $table) {
            static::assertIsString($table);
            $lignes = substr_count((string) $zip->getFromName('tables/' . $table . '.csv'), "\n");
            static::assertSame(1 + (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $table), $lignes, $table);
        }
        static::assertStringContainsString('"Jeanne Martin"', (string) $zip->getFromName('tables/stock_panier.csv'));
        static::assertStringContainsString("'+33102030405", (string) $zip->getFromName('tables/stock_panier.csv'));
        static::assertStringContainsString('Décoration;Libre;;oui', (string) $zip->getFromName('reimportable/etiquettes.csv'));
        static::assertSame('image', $zip->getFromName(sprintf('photos/A-1_%d.png', $objet->getId())));
        static::assertStringContainsString('coordonnées des emprunteurs', (string) $zip->getFromName('LISEZMOI.txt'));
        $zip->close();
        unlink($chemin);
        static::assertSame([], $this->service(StockSauvegardeService::class)->lister());
    }

    public function testSiLaSauvegardeEchoueRienNEstSupprime(): void
    {
        $longere = $this->lieu('LON');
        $this->objet('A-1', $longere);
        $mots = $this->accepter($this->choisirLieux([$longere->getId()]));
        // Un fichier à la place du dossier : l'écriture est impossible
        (new Filesystem())->dumpFile($this->dossier('stock.sauvegardes_dir'), 'x');

        $this->client->submit($mots->filter('#gs-suppr-executer')->form(['mots' => $mots->filter('#gs-suppr-mots')->text()]));
        static::assertSame(['A-1'], $this->numeros());
        static::assertStringContainsString('La sauvegarde n’a pas pu être écrite', $this->client->followRedirect()->filter('body')->text());
    }
}
