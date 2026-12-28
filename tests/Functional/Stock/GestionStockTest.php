<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Entity\StockEmprunt;
use App\Service\StockDossierService;
use App\Service\StockLocalisationService;
use App\Service\StockObjetService;
use App\Tests\Factory\UserFactory;
use App\Tests\Support\CompteStockTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Module « Gestion du stock » (/gestion-stock) : règles métier et écrans, vérifiés par les commandes app:stock:verifier*,
 * et accès à l'accueil et aux dossiers selon le rôle.
 */
#[Group('functional')]
final class GestionStockTest extends WebTestCase
{
    use CompteStockTrait;

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function commandes(): iterable
    {
        yield 'règles métier' => ['app:stock:verifier-gestion', ['mode' => 'tout']];
        yield 'écrans' => ['app:stock:verifier-ecrans', []];
        yield 'retour partiel' => ['app:stock:verifier', ['quoi' => 'retour']];
        yield 'dossier clôturé' => ['app:stock:verifier', ['quoi' => 'cloture']];
        yield 'retour en excès' => ['app:stock:verifier', ['quoi' => 'exces']];
        yield 'emprunt' => ['app:stock:verifier-emprunt', ['quoi' => 'emprunt']];
        yield 'emprunt refusé' => ['app:stock:verifier-emprunt', ['quoi' => 'refus']];
    }

    /** @param array<string, string> $arguments */
    #[DataProvider('commandes')]
    public function testLesVerificationsDuModuleReussissent(string $commande, array $arguments): void
    {
        $noyau = static::bootKernel();
        UserFactory::createOne(['roles' => ['ROLE_USER']]);

        $testeur = new CommandTester((new Application($noyau))->find($commande));
        $code = $testeur->execute($arguments);

        static::assertSame(0, $code, $testeur->getDisplay());
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function acces(): iterable
    {
        yield 'administrateur du stock, accueil' => ['ROLE_STOCK_ADMIN', '/gestion-stock', true];
        yield 'administrateur du stock, dossiers' => ['ROLE_STOCK_ADMIN', '/gestion-stock/dossiers', true];
        yield 'responsable de localisation, dossiers' => ['RESPONSABLE:CONT1', '/gestion-stock/dossiers', true];
        yield 'scénariste, accueil' => ['ROLE_SCENARISTE', '/gestion-stock', true];
        yield 'scénariste, dossiers' => ['ROLE_SCENARISTE', '/gestion-stock/dossiers', false];
        yield 'compte simple, accueil' => ['ROLE_USER', '/gestion-stock', false];
        yield 'ancien rôle stock, accueil' => ['ROLE_STOCK', '/gestion-stock', false];
    }

    #[DataProvider('acces')]
    public function testAccesSelonLeRole(string $role, string $url, bool $autorise): void
    {
        $client = static::createClient();
        static::getContainer()->get(StockLocalisationService::class)->creer('Localisation de test', 'CONT1');
        $client->loginUser($this->compteStock($role));
        $client->request('GET', $url);

        if ($autorise) {
            static::assertResponseIsSuccessful();
        } else {
            static::assertResponseRedirects('/access_denied');
        }
    }

    /** @return iterable<string, array{string, bool}> */
    public static function onglets(): iterable
    {
        yield 'administrateur du stock' => ['ROLE_STOCK_ADMIN', true];
        yield 'responsable de localisation' => ['RESPONSABLE:CONT1', true];
        yield 'scénariste' => ['ROLE_SCENARISTE', false];
    }

    /** L'onglet « Dossiers d'emprunt » est réservé à la logistique ; l'ancien onglet « Demandes » n'existe plus. */
    #[DataProvider('onglets')]
    public function testOngletDesDossiers(string $role, bool $visible): void
    {
        $client = static::createClient();
        static::getContainer()->get(StockLocalisationService::class)->creer('Localisation de test', 'CONT1');
        $client->loginUser($this->compteStock($role));
        $page = $client->request('GET', '/gestion-stock');

        static::assertResponseIsSuccessful();
        static::assertSame($visible, $page->filter('a[href="/gestion-stock/dossiers"]')->count() > 0);
        static::assertCount(0, $page->filter('a[href="/gestion-stock/demandes"]'));
    }

    /** Seul l'administrateur du stock supprime un dossier : bouton, fenêtre de confirmation, puis suppression. */
    public function testSuppressionDUnDossier(): void
    {
        $client = static::createClient();
        $conteneur = static::getContainer();
        $administrateur = UserFactory::createOne(['roles' => ['ROLE_STOCK_ADMIN']]);
        $localisation = $conteneur->get(StockLocalisationService::class)->creer('Suppression', 'SUPPR1');
        $responsable = $this->compteStock('RESPONSABLE:SUPPR1');
        $objet = $conteneur->get(StockObjetService::class)->creer([
            'numero' => 'LOG-SUPPR1-R1',
            'nom' => 'Objet à emprunter',
            'nature' => 'HRP',
            'localisation' => $localisation,
            'etat' => 'Bon état',
            'proprietaire' => 'Test',
            'nombre' => 5,
            'unite' => 'U',
            'empruntable' => true,
        ]);
        $emprunt = (new StockEmprunt())
            ->setDateEmprunt(new \DateTimeImmutable('today'))
            ->setNumeroDossier('TEST-SUPPR-1')
            ->setNomEmprunteur('Testeur')
            ->setTelephone('0600000000')
            ->setRaisonEmprunt('Test')
            ->setLieuUtilisation('Ici')
            ->setMontantCaution('0.00');
        $id = (int) $conteneur
            ->get(StockDossierService::class)
            ->creerDossier($emprunt, $administrateur, [['objet' => $objet, 'quantite' => 2]])
            ->getId();
        $fiche = '/gestion-stock/dossiers/' . $id;

        $client->loginUser($responsable);
        $page = $client->request('GET', $fiche);
        static::assertResponseIsSuccessful();
        static::assertCount(0, $page->filter('#gs-suppr-dlg'));
        $client->request('POST', $fiche . '/supprimer');
        static::assertResponseRedirects('/access_denied');

        $client->loginUser($administrateur);
        $page = $client->request('GET', $fiche);
        static::assertResponseIsSuccessful();
        $client->submit($page->filter('#gs-suppr-dlg form')->form());
        static::assertResponseRedirects('/gestion-stock/dossiers');
        $client->request('GET', $fiche);
        static::assertResponseStatusCodeSame(404);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function menu(): iterable
    {
        yield 'administrateur' => ['ROLE_ADMIN', true];
        yield 'administrateur du stock' => ['ROLE_STOCK_ADMIN', true];
        yield 'responsable de localisation' => ['RESPONSABLE:CONT1', true];
        yield 'scénariste' => ['ROLE_SCENARISTE', true];
        yield 'ancien rôle stock' => ['ROLE_STOCK', false];
        yield 'compte simple' => ['ROLE_USER', false];
    }

    /** Le menu du site propose « Gestion de stock » aux seuls comptes qui ont accès au module. */
    #[DataProvider('menu')]
    public function testLienDansLeMenuDuSite(string $role, bool $visible): void
    {
        $client = static::createClient();
        static::getContainer()->get(StockLocalisationService::class)->creer('Localisation de test', 'CONT1');
        $client->loginUser($this->compteStock($role));
        $page = $client->request('GET', '/');

        static::assertResponseIsSuccessful();
        static::assertSame($visible ? 1 : 0, $page->filter('nav a.nav-link[href="/gestion-stock"]')->count());
    }

    /** Photo d'un objet : envoi, affichage, refus d'un fichier qui n'est pas une image, droits et suppression. */
    public function testPhotoDUnObjet(): void
    {
        $client = static::createClient();
        $conteneur = static::getContainer();
        $administrateur = UserFactory::createOne(['roles' => ['ROLE_STOCK_ADMIN']]);
        $scenariste = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
        $localisation = $conteneur->get(StockLocalisationService::class)->creer('Photo', 'PHOTO1');
        $objet = $conteneur->get(StockObjetService::class)->creer([
            'numero' => 'LOG-PHOTO1-R1',
            'nom' => 'Objet photographié',
            'nature' => 'HRP',
            'localisation' => $localisation,
            'etat' => 'Bon état',
            'proprietaire' => 'Test',
            'nombre' => 1,
            'unite' => 'U',
            'empruntable' => true,
        ]);
        $fiche = '/gestion-stock/objets/' . $objet->getId();
        $image = tempnam(sys_get_temp_dir(), prefix: 'gs') . '.png';
        file_put_contents($image, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', strict: true));
        $texte = tempnam(sys_get_temp_dir(), prefix: 'gs') . '.jpg';
        file_put_contents($texte, 'ceci n’est pas une image');

        $client->loginUser($administrateur);
        $client->request('GET', $fiche . '/photo');
        static::assertResponseStatusCodeSame(404);

        $formulaire = $client
            ->request('GET', $fiche . '/modifier')
            ->filter('form[name="form"]')
            ->form();
        $formulaire['form[photo]']->upload($texte);
        $client->submit($formulaire);
        static::assertStringContainsString('Format non accepté', (string) $client->getResponse()->getContent());
        static::assertCount(0, $client->request('GET', $fiche)->filter('.gs-photo-voir'));
        static::assertCount(0, $client->request('GET', '/gestion-stock/objets')->filter('.gs-montrer'));

        $formulaire = $client
            ->request('GET', $fiche . '/modifier')
            ->filter('form[name="form"]')
            ->form();
        $formulaire['form[photo]']->upload($image);
        $client->submit($formulaire);
        $page = $client->followRedirect();
        static::assertCount(1, $page->filter('.gs-photo-voir'));
        $client->request('GET', $fiche . '/photo');
        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'image/png');

        $client->loginUser($scenariste);
        $page = $client->request('GET', $fiche);
        static::assertCount(1, $page->filter('.gs-photo-voir'));
        static::assertCount(0, $page->filter('a[href$="/modifier"]'));
        $lien = $client->request('GET', '/gestion-stock/objets')->filter('.gs-montrer');
        static::assertSame('Montrer l’image', $lien->text());
        $client->request('GET', (string) $lien->attr('href'));
        static::assertResponseHeaderSame('Content-Type', 'image/png');
        $client->request('GET', $fiche . '/modifier');
        static::assertResponseRedirects('/access_denied');

        $client->loginUser($administrateur);
        $formulaire = $client
            ->request('GET', $fiche . '/modifier')
            ->filter('form[name="form"]')
            ->form();
        $formulaire->setValues(['form' => ['supprimerPhoto' => '1']]);
        $client->submit($formulaire);
        $client->request('GET', $fiche . '/photo');
        static::assertResponseStatusCodeSame(404);

        unlink($image);
        unlink($texte);
    }
}
