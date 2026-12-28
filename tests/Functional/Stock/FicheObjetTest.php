<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\User;
use App\Repository\StockRangementRepository;
use App\Service\StockLocalisationService;
use App\Service\StockObjetService;
use App\Service\StockRangementService;
use App\Service\StockTagService;
use App\Service\StockTransfertService;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Support\CompteStockTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;

/**
 * Fiche objet : caractéristiques, achat et facture.
 */
#[Group('functional')]
final class FicheObjetTest extends WebTestCase
{
    use CompteStockTrait;

    private const string PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private KernelBrowser $client;

    private StockObjet $objet;

    private User $administrateur;

    /** @var list<string> */
    private array $fichiers = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->administrateur = UserFactory::createOne(['roles' => ['ROLE_STOCK_ADMIN']]);
        $localisation = static::getContainer()->get(StockLocalisationService::class)->creer('Achat', 'ACHAT1');
        $this->objet = static::getContainer()
            ->get(StockObjetService::class)
            ->creer([
                'numero' => 'LOG-ACHAT1-R1',
                'nom' => 'Objet acheté',
                'nature' => 'HRP',
                'localisation' => $localisation,
                'etat' => 'Bon état',
                'proprietaire' => 'Test',
                'nombre' => 5,
                'unite' => 'U',
                'empruntable' => true,
            ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $fichier) {
            unlink($fichier);
        }
        parent::tearDown();
    }

    private function fiche(): string
    {
        return '/gestion-stock/objets/' . $this->objet->getId();
    }

    private function fichier(string $contenu, string $extension): string
    {
        $chemin = sys_get_temp_dir() . '/gs' . bin2hex(random_bytes(6)) . $extension;
        file_put_contents($chemin, $contenu);
        $this->fichiers[] = $chemin;

        return $chemin;
    }

    /** @return array<string, mixed> */
    private function enBase(): array
    {
        $ligne = static::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAssociative('SELECT * FROM stock_objet WHERE id = ?', [$this->objet->getId()]);
        static::assertIsArray($ligne);

        return $ligne;
    }

    /** @param array<string, string|list<string>> $valeurs */
    private function modifier(array $valeurs): void
    {
        $formulaire = $this->client
            ->request('GET', $this->fiche() . '/modifier')
            ->filter('form[name="form"]')
            ->form();
        $formulaire->setValues(['form' => $valeurs]);
        $this->client->submit($formulaire);
    }

    private function formulaireModifier(): Form
    {
        return $this->client
            ->request('GET', $this->fiche() . '/modifier')
            ->filter('form[name="form"]')
            ->form();
    }

    private function supprimerFacture(): void
    {
        $formulaire = $this->formulaireModifier();
        $case = $formulaire['form[supprimerFacture]'];
        static::assertInstanceOf(ChoiceFormField::class, $case);
        $case->tick();
        $this->client->submit($formulaire);
    }

    private function envoyer(string $chemin): void
    {
        $formulaire = $this->formulaireModifier();
        $formulaire['form[facture]']->upload($chemin);
        $this->client->submit($formulaire);
        if ($this->client->getResponse()->isRedirect()) {
            $this->client->followRedirect();
        }
    }

    public function testToutEstFacultatif(): void
    {
        $this->client->loginUser($this->administrateur);
        $page = $this->client->request('GET', $this->fiche());
        static::assertSame(['caracteristiques', 'photo', 'achat'], array_values(array_intersect($page->filter('section.lm-card')->extract(['id']), ['caracteristiques', 'photo', 'achat'])));

        $this->modifier([]);
        static::assertResponseRedirects($this->fiche());
        $ligne = $this->enBase();
        $colonnes = [
            'largeur',
            'longueur',
            'hauteur',
            'masse',
            'couleur',
            'date_achat',
            'duree_garantie',
            'prix_achat',
            'responsable_achat_id',
            'responsable_achat_nom',
            'facture',
        ];
        foreach ($colonnes as $colonne) {
            static::assertNull($ligne[$colonne], $colonne);
        }
    }

    public function testSaisieDesCaracteristiquesEtDeLAchat(): void
    {
        $this->client->loginUser($this->administrateur);
        $this->modifier([
            'unite' => 'Centimètre',
            'largeur' => '120.5',
            'longueur' => '80',
            'hauteur' => '0',
            'masse' => '2.75',
            'couleur' => 'Bois naturel',
            'dateAchat' => '2026-01-31',
            'typeAchat' => 'Occasion',
            'dureeGarantie' => '13',
            'prixAchat' => '1249.90',
            'responsableAchat' => 'Jean  Personne-Inconnue',
        ]);
        static::assertResponseRedirects($this->fiche());
        $texte = $this->client
            ->followRedirect()
            ->filter('#caracteristiques, #achat')
            ->each(static fn ($section): string => $section->text());
        $texte = implode(' ', $texte);
        foreach (['120,5 cm', '80 cm', '0 cm', '2,75 kg', 'Bois naturel', '31/01/2026', 'Achat d’occasion', '13 mois', '28/02/2027', '1 249,90 €', 'Jean Personne-Inconnue'] as $attendu) {
            static::assertStringContainsString($attendu, $texte);
        }
        static::assertStringNotContainsString('Utilisateur du site', $texte);
        static::assertSame('Centimètre', $this->enBase()['unite']);

        // Une valeur peut être effacée ensuite.
        $this->modifier(['largeur' => '', 'responsableAchat' => '']);
        $ligne = $this->enBase();
        static::assertNull($ligne['largeur']);
        static::assertSame('Occasion', $ligne['type_achat']);
        static::assertNull($ligne['responsable_achat_nom']);
        static::assertSame('80.0', $ligne['longueur']);
    }

    #[TestWith(['camille durand'])]
    #[TestWith(['DURAND Camille'])]
    #[TestWith(['PSEUDO-camille'])]
    public function testLeResponsableEstReconnu(string $saisie): void
    {
        $compte = UserFactory::createOne([
            'username' => 'pseudo-camille',
            'etatCivil' => EtatCivilFactory::new(['prenom' => 'Camille', 'nom' => 'Durand']),
        ]);
        $this->client->loginUser($this->administrateur);
        $this->modifier(['responsableAchat' => $saisie]);

        $ligne = $this->enBase();
        static::assertSame($compte->getId(), (int) $ligne['responsable_achat_id']);
        static::assertNull($ligne['responsable_achat_nom']);
        $achat = $this->client->request('GET', $this->fiche())->filter('#achat')->text();
        static::assertStringContainsString('Camille Durand', $achat);
        static::assertStringContainsString('Utilisateur du site', $achat);

        // Supprimer le compte ne bloque pas et garde l'objet.
        static::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('DELETE FROM user WHERE id = ?', [$compte->getId()]);
        static::assertNull($this->enBase()['responsable_achat_id']);
    }

    #[TestWith(['largeur', '-1'])]
    #[TestWith(['prixAchat', '-5'])]
    #[TestWith(['dureeGarantie', '-2'])]
    #[TestWith(['dateAchat', '2999-01-01'])]
    public function testUneValeurImpossibleEstRefusee(string $champ, string $valeur): void
    {
        $this->client->loginUser($this->administrateur);
        $this->modifier([$champ => $valeur]);
        static::assertFalse($this->client->getResponse()->isRedirect());
        static::assertNull($this->enBase()['largeur']);
        static::assertNull($this->enBase()['date_achat']);
    }

    public function testFacture(): void
    {
        $this->client->loginUser($this->administrateur);
        $this->client->request('GET', $this->fiche() . '/facture');
        static::assertResponseStatusCodeSame(404);

        $this->envoyer($this->fichier('<script>alert(1)</script>', '.pdf'));
        static::assertNull($this->enBase()['facture']);
        static::assertSelectorTextContains('.gs', 'Format non accepté');

        $this->envoyer($this->fichier(self::PDF, '.pdf'));
        static::assertSelectorExists('#gs-facture-voir');
        // Rien n'est affiché ni chargé avant le clic.
        static::assertSelectorExists('#gs-facture-dlg iframe[data-src]:not([src])');
        $this->client->request('GET', $this->fiche() . '/facture');
        static::assertResponseHeaderSame('Content-Type', 'application/pdf');
        static::assertStringStartsWith('inline', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        $this->client->request('GET', $this->fiche() . '/facture?telecharger=1');
        static::assertStringStartsWith('attachment', (string) $this->client->getResponse()->headers->get('Content-Disposition'));

        $dossier = (string) static::getContainer()->getParameter('stock.factures_dir');
        $ancienne = $dossier . '/' . $this->enBase()['facture'];
        static::assertFileExists($ancienne);
        $this->envoyer($this->fichier((string) base64_decode(self::PNG, strict: true), '.png'));
        static::assertFileDoesNotExist($ancienne);
        static::assertSelectorExists('#gs-facture-dlg img[data-src]:not([src])');

        // Fichier perdu sur le serveur : la fiche le dit au lieu d'annoncer « Aucune facture ».
        rename($dossier . '/' . $this->enBase()['facture'], $ancienne);
        $this->client->request('GET', $this->fiche());
        static::assertSelectorNotExists('#gs-facture-voir');
        static::assertSelectorTextContains('#achat', 'introuvable');
        unlink($ancienne);

        $this->supprimerFacture();
        static::assertNull($this->enBase()['facture']);
    }

    public function testLAchatEstReserveALaLogistique(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $page = $this->client->request('GET', $this->fiche());
        static::assertCount(1, $page->filter('#caracteristiques'));
        static::assertCount(0, $page->filter('#achat'));
        $this->client->request('GET', $this->fiche() . '/facture');
        static::assertResponseRedirects('/access_denied');

        // Responsable d'une autre localisation : il voit, sans pouvoir changer.
        static::getContainer()->get(StockLocalisationService::class)->creer('Autre', 'AUTRE');
        $this->client->loginUser($this->compteStock('RESPONSABLE:AUTRE'));
        $page = $this->client->request('GET', $this->fiche());
        static::assertCount(1, $page->filter('#achat'));
        static::assertCount(0, $page->filter('a[href$="/modifier"]'));
        $this->client->request('GET', $this->fiche() . '/modifier');
        static::assertResponseRedirects('/access_denied');
    }

    /** Même un administrateur ne change rien depuis la fiche : il passe par « Modifier ». */
    #[TestWith(['ROLE_STOCK_ADMIN'])]
    #[TestWith(['RESPONSABLE:ACHAT1'])]
    public function testLaFicheEstEnLectureSeule(string $role): void
    {
        $this->client->loginUser($this->compteStock($role));
        $page = $this->client->request('GET', $this->fiche());
        static::assertCount(0, $page->filter('#photo form, #achat form, #caracteristiques form, .gs input[type="file"]'));
        static::assertCount(1, $page->filter('a[href$="/modifier"]'));
        $this->client->request('POST', $this->fiche() . '/facture');
        static::assertResponseStatusCodeSame(405);
        $this->client->request('GET', $this->fiche() . '/modifier');
        static::assertResponseIsSuccessful();
        static::assertSelectorExists('input[name="form[photo]"]');
        static::assertSelectorExists('input[name="form[facture]"]');
    }

    public function testUnTransfertPartielRecopieLesInformations(): void
    {
        $this->client->loginUser($this->administrateur);
        $this->modifier(['largeur' => '10', 'couleur' => 'Rouge', 'prixAchat' => '12', 'responsableAchat' => 'Nom Libre']);
        $this->envoyer($this->fichier(self::PDF, '.pdf'));

        $conteneur = static::getContainer();
        $em = $conteneur->get(EntityManagerInterface::class);
        $objet = $em->find(StockObjet::class, $this->objet->getId());
        $responsable = $em->find(User::class, $this->administrateur->getId());
        static::assertNotNull($objet);
        static::assertNotNull($responsable);
        $arrivee = $conteneur->get(StockLocalisationService::class)->creer('Arrivée', 'ARRIVEE1');
        $copie = $conteneur->get(StockTransfertService::class)->transferer($objet, 2, $arrivee, null, $responsable, 'LOG-ARRIVEE1-R1')->getObjetDestination();
        static::assertNotNull($copie);
        static::assertNotSame($objet->getId(), $copie->getId());
        static::assertSame('Rouge', $copie->getCouleur());
        static::assertSame('Nom Libre', $copie->getResponsableAchatNom());
        static::assertSame($objet->getFacture(), $copie->getFacture());

        // Supprimer la facture d'une fiche ne la retire pas à l'autre.
        $this->supprimerFacture();
        $this->client->request('GET', '/gestion-stock/objets/' . $copie->getId() . '/facture');
        static::assertResponseIsSuccessful();
    }

    /** @param array<string, string|list<string>> $valeurs */
    private function nouveau(array $valeurs, ?string $photo = null, ?string $facture = null): void
    {
        $formulaire = $this->client->request('GET', '/gestion-stock/objets/nouveau')->filter('form[name="form"]')->form();
        $formulaire->setValues(['form' => $valeurs + ['nom' => 'Nouveau', 'proprietaire' => 'Test']]);
        if (null !== $photo) {
            $formulaire['form[photo]']->upload($photo);
        }
        if (null !== $facture) {
            $formulaire['form[facture]']->upload($facture);
        }
        $this->client->submit($formulaire);
    }

    /** @return array<string, mixed>|null */
    private function dernier(): ?array
    {
        $ligne = static::getContainer()
            ->get(EntityManagerInterface::class)
            ->getConnection()
            ->fetchAssociative('SELECT * FROM stock_objet WHERE id > ? ORDER BY id DESC LIMIT 1', [$this->objet->getId()]);

        return false === $ligne ? null : $ligne;
    }

    public function testNouvelObjetDansLOrdreDemande(): void
    {
        $this->client->loginUser($this->administrateur);
        $page = $this->client->request('GET', '/gestion-stock/objets/nouveau');
        $champs = array_values(array_unique($page->filter('form[name="form"] [name^="form["]')->extract(['name'])));
        static::assertSame(['form[famille]', 'form[localisation]', 'form[rangement]', 'form[numero]', 'form[nom]'], array_slice($champs, 0, 5));
        static::assertSame(['LOG', 'OBJ', 'COS', 'DEC'], $page->filter('input[name="form[famille]"]')->extract(['value']));
        static::assertCount(0, $page->filter('input[name="form[famille]"][checked]'));
        static::assertSame(['Neuf', 'Occasion'], $page->filter('input[name="form[typeAchat]"]')->extract(['value']));
        static::assertSame(['Neuf'], $page->filter('input[name="form[typeAchat]"][checked]')->extract(['value']));

        $page = $this->client->request('GET', $this->fiche() . '/modifier');
        static::assertSame(['Neuf'], $page->filter('input[name="form[typeAchat]"][checked]')->extract(['value']));
        static::assertCount(2, $page->filter('input[type="file"]'));
    }

    public function testLeNumeroEstAttribueAutomatiquement(): void
    {
        $this->client->loginUser($this->administrateur);
        $localisation = $this->objet->getLocalisation();
        static::assertNotNull($localisation);
        $rangements = static::getContainer()->get(StockRangementService::class);
        $rangement = $rangements->creer($localisation, 'RA');
        $voisin = $rangements->creer($localisation, 'R');
        $choix = ['famille' => 'DEC', 'localisation' => (string) $localisation->getId(), 'rangement' => (string) $rangement->getId()];

        // Un trou n'est pas réutilisé, et un numéro qui n'a pas la forme attendue est ignoré.
        foreach (['DEC-ACHAT1-RA007', 'DEC-ACHAT1-RA050bis', 'LOG-ACHAT1-RA090'] as $numero) {
            $this->nouveau(['numero' => $numero] + $choix);
            static::assertSame($numero, $this->dernier()['numero'] ?? null);
        }

        $this->client->request('GET', '/gestion-stock/objets/numero?' . http_build_query($choix));
        static::assertSame('{"numero":"DEC-ACHAT1-RA008"}', $this->client->getResponse()->getContent());
        $this->nouveau($choix);
        static::assertSame('DEC-ACHAT1-RA008', $this->dernier()['numero'] ?? null);
        static::assertStringContainsString('DEC-ACHAT1-RA008', $this->client->followRedirect()->text());
        $this->nouveau($choix);
        static::assertSame('DEC-ACHAT1-RA009', $this->dernier()['numero'] ?? null);

        $this->nouveau(['rangement' => (string) $voisin->getId()] + $choix);
        static::assertSame('DEC-ACHAT1-R001', $this->dernier()['numero'] ?? null);
        $horsRangement = static::getContainer()->get(StockRangementRepository::class)->findOneByCodeEtLocalisation('NA', $localisation);
        static::assertNotNull($horsRangement);
        $this->nouveau(['rangement' => (string) $horsRangement->getId()] + $choix);
        static::assertSame('DEC-ACHAT1-NA001', $this->dernier()['numero'] ?? null);
    }

    public function testLeNumeroResteReserveALaLogistique(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->client->request('GET', '/gestion-stock/objets/numero');
        static::assertResponseRedirects('/access_denied');
    }

    public function testPhotoEtFactureDansLesFormulaires(): void
    {
        $this->client->loginUser($this->administrateur);
        $choix = ['famille' => 'OBJ', 'localisation' => (string) $this->objet->getLocalisation()?->getId()];
        $image = $this->fichier((string) base64_decode(self::PNG, strict: true), '.png');

        // Mauvais format : rien n'est créé.
        $this->nouveau($choix, $this->fichier('texte', '.png'));
        static::assertFalse($this->client->getResponse()->isRedirect());
        static::assertStringContainsString('Format non accepté', (string) $this->client->getResponse()->getContent());
        static::assertNull($this->dernier());

        $etiquette = static::getContainer()->get(StockTagService::class)->creer('Étiquette test');
        $this->nouveau($choix + ['tags' => [(string) $etiquette->getId()]], $image, $this->fichier(self::PDF, '.pdf'));
        $ligne = $this->dernier();
        static::assertStringEndsWith('.png', (string) ($ligne['photo'] ?? ''));
        static::assertStringEndsWith('.pdf', (string) ($ligne['facture'] ?? ''));
        $this->client->followRedirect();
        static::assertSelectorTextContains('.gs', 'Étiquette test');

        // Modification : les fichiers sont ajoutés, puis gardés quand rien n'est choisi.
        $formulaire = $this->client
            ->request('GET', $this->fiche() . '/modifier')
            ->filter('form[name="form"]')
            ->form();
        $formulaire['form[photo]']->upload($image);
        $formulaire['form[facture]']->upload($image);
        $this->client->submit($formulaire);
        $avant = $this->enBase();
        static::assertNotNull($avant['photo']);
        static::assertNotNull($avant['facture']);
        $this->modifier(['largeur' => '3']);
        static::assertSame([$avant['photo'], $avant['facture']], [$this->enBase()['photo'], $this->enBase()['facture']]);
        static::assertSame('Neuf', $this->enBase()['type_achat']);
    }

    /** @return list<string> une ligne « date | action | utilisateur » par trace, sans l'heure */
    private function historique(): array
    {
        return $this->client
            ->request('GET', $this->fiche())
            ->filter('#historique tbody tr')
            ->each(static fn ($ligne): string => substr($ligne->filter('td')->eq(0)->text(), 0, 10) . ' | ' . $ligne->filter('td')->eq(1)->text() . ' | ' . $ligne->filter('td')->eq(2)->text());
    }

    public function testHistoriqueDesCreationsEtModifications(): void
    {
        $jour = (new \DateTimeImmutable())->format('d/m/Y');
        $createur = UserFactory::createOne(['roles' => ['ROLE_STOCK_ADMIN'], 'username' => 'pseudo-createur']);
        $modificateur = $this->compteStock('RESPONSABLE:ACHAT1', ['etatCivil' => EtatCivilFactory::new(['prenom' => 'Camille', 'nom' => 'Durand'])]);

        $this->client->loginUser($createur);
        $this->nouveau(['famille' => 'OBJ', 'localisation' => (string) $this->objet->getLocalisation()?->getId()]);
        $id = (int) ($this->dernier()['id'] ?? 0);
        $objet = static::getContainer()->get(EntityManagerInterface::class)->find(StockObjet::class, $id);
        static::assertNotNull($objet);
        $this->objet = $objet;
        $creation = $jour . ' | Création | pseudo-createur';
        static::assertSame([$creation], $this->historique());

        $this->client->loginUser($modificateur);
        $this->modifier(['masse' => '2.5', 'dateAchat' => '2026-01-31', 'prixAchat' => '12']);
        $modification = $jour . ' | Modification | Camille Durand';
        static::assertSame([$modification, $creation], $this->historique());

        // Enregistrer sans rien changer ne laisse pas de trace ; une valeur refusée non plus.
        $this->modifier([]);
        $this->modifier(['largeur' => '-1']);
        static::assertCount(2, $this->historique());

        // Champs et fichier ensemble : une seule trace. Fichier seul : une trace aussi.
        $this->envoyer($this->fichier(self::PDF, '.pdf'));
        static::assertCount(3, $this->historique());
        $this->supprimerFacture();
        static::assertCount(4, $this->historique());

        // Le compte supprimé disparaît, pas la trace.
        static::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('DELETE FROM user WHERE id = ?', [$createur->getId()]);
        static::assertSame($jour . ' | Création | —', array_last($this->historique()));
    }

    public function testHistoriqueDUnAncienObjetEtDUnTransfert(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('DELETE FROM stock_historique');
        $em->getConnection()->executeStatement("UPDATE stock_objet SET creation_date = '2026-03-02' WHERE id = ?", [$this->objet->getId()]);
        $em->refresh($this->objet);
        $arrivee = static::getContainer()->get(StockLocalisationService::class)->creer('Arrivée', 'ARRIVEE1');
        $copie = static::getContainer()->get(StockTransfertService::class)->transferer($this->objet, 2, $arrivee, null, $this->administrateur, 'LOG-ARRIVEE1-R1')->getObjetDestination();
        static::assertNotNull($copie);

        $this->client->loginUser($this->administrateur);
        $jour = (new \DateTimeImmutable())->format('d/m/Y');
        $nom = $this->administrateur->getUsername();
        static::assertSame([$jour . ' | Transfert | ' . $nom, '02/03/2026 | Création | —'], $this->historique());
        $this->objet = $copie;
        static::assertSame([$jour . ' | Transfert | ' . $nom, $jour . ' | Création | ' . $nom], $this->historique());
    }

    public function testLesEtiquettesSontRangeesParFamille(): void
    {
        $etiquettes = static::getContainer()->get(StockTagService::class);
        $etiquettes->creer('Libre');
        $etiquettes->creer('Eclairage', famille: 'Logistique');
        $deco = $etiquettes->creer('Eclairage', 'bougies', famille: 'décoration');
        $etiquettes->creer('Aimant', famille: 'Zoo');
        $etiquettes->creer('Audio', famille: 'Logistique');
        static::assertSame('Décoration', $deco->getFamille());

        $this->client->loginUser($this->administrateur);
        foreach (['/gestion-stock/objets/nouveau', $this->fiche() . '/modifier'] as $adresse) {
            $groupes = $this->client
                ->request('GET', $adresse)
                ->filter('.gs-famille')
                ->each(static fn ($groupe): string => $groupe->filter('h3')->text() . ' : ' . implode(', ', $groupe->filter('label')->each(static fn ($nom): string => $nom->text())));
            static::assertSame(['Décoration : Eclairage', 'Logistique : Audio, Eclairage', 'Zoo : Aimant', 'Sans famille : Libre'], $groupes);
        }

        // La case cochée est bien celle de la famille choisie.
        $this->modifier(['tags' => [(string) $deco->getId()]]);
        $page = $this->client->request('GET', $this->fiche());
        static::assertSame(['Famille Décoration'], $page->filter('.gs-badge[title^="Famille"]')->extract(['title']));
        static::assertCount(1, $this->client->request('GET', $this->fiche() . '/modifier')->filter('.gs-etiquettes input[checked]'));

        $page = $this->client->request('GET', '/gestion-stock/etiquettes');
        static::assertSame(['Décoration', 'Logistique', 'Logistique', 'Zoo', '—'], $page->filter('td[data-label="Famille"]')->each(static fn ($case): string => $case->text()));
    }

    public function testFamilleDansLeFormulaireDEtiquette(): void
    {
        $etiquettes = static::getContainer()->get(StockTagService::class);
        $etiquettes->creer('Tente', famille: 'Logistique');
        $this->client->loginUser($this->administrateur);
        $envoyer = function (array $valeurs): void {
            $formulaire = $this->client
                ->request('GET', '/gestion-stock/etiquettes/nouvelle')
                ->filter('form[name="form"]')
                ->form();
            $formulaire->setValues(['form' => $valeurs]);
            $this->client->submit($formulaire);
        };

        $envoyer(['nom' => 'tente', 'famille' => 'Logistique']);
        static::assertStringContainsString('existe déjà dans la famille « Logistique »', (string) $this->client->getResponse()->getContent());
        $envoyer(['nom' => 'Tente', 'famille' => 'Décoration']);
        static::assertResponseRedirects('/gestion-stock/etiquettes');
        $envoyer(['nom' => 'Barnum', 'nouvelleFamille' => 'Extérieur']);
        static::assertResponseRedirects('/gestion-stock/etiquettes');

        $page = $this->client->request('GET', '/gestion-stock/etiquettes/nouvelle');
        static::assertContains('Extérieur', $page->filter('#form_famille option')->extract(['value']));
        static::assertContains('Armement', $page->filter('#form_famille option')->extract(['value']));
    }

    public function testLaMatiereEstUneListeDesCaracteristiques(): void
    {
        $etiquettes = static::getContainer()->get(StockTagService::class);
        $bois = $etiquettes->creer('Bois', famille: 'Matières');
        $cuir = $etiquettes->creer('Cuir', famille: 'Matières');
        $tente = $etiquettes->creer('Tente', famille: 'Logistique');
        $this->client->loginUser($this->administrateur);

        $page = $this->client->request('GET', $this->fiche() . '/modifier');
        static::assertSame(['Logistique'], $page->filter('.gs-famille h3')->each(static fn ($titre): string => $titre->text()));
        static::assertSame(['', (string) $bois->getId(), (string) $cuir->getId()], $page->filter('#form_matiere option')->extract(['value']));
        $champs = $page->filter('form[name="form"] select')->extract(['name']);
        static::assertSame('form[matiere]', $champs[(int) array_search('form[couleur]', $champs, true) + 1]);

        $this->modifier(['matiere' => (string) $bois->getId(), 'tags' => [(string) $tente->getId()]]);
        $lire = function (): array {
            $page = $this->client->request('GET', $this->fiche());

            return [$page->filter('#caracteristiques td')->last()->text(), $page->filter('.gs-badge[title^="Famille"]')->each(static fn ($badge): string => $badge->text())];
        };
        static::assertSame(['Bois', ['Tente']], $lire());

        // Changer un autre champ garde la matière ; la vider ne touche pas aux autres étiquettes.
        $this->modifier(['masse' => '2']);
        static::assertSame(['Bois', ['Tente']], $lire());
        $this->modifier(['matiere' => '']);
        static::assertSame(['—', ['Tente']], $lire());

        $this->nouveau(['famille' => 'OBJ', 'localisation' => (string) $this->objet->getLocalisation()?->getId(), 'matiere' => (string) $cuir->getId()]);
        static::assertSame('Cuir', $this->client->followRedirect()->filter('#caracteristiques td')->last()->text());
    }

    /** @return array<string, list<string>> libellés des rangements proposés, par localisation */
    private function rangementsProposes(string $adresse): array
    {
        $listes = [];
        foreach ($this->client->request('GET', $adresse)->filter('select[name="form[rangement]"] option[data-localisation]') as $option) {
            static::assertInstanceOf(\DOMElement::class, $option);
            $listes[$option->getAttribute('data-localisation')][] = trim($option->textContent);
        }

        return $listes;
    }

    public function testRangementsDeChaqueLocalisation(): void
    {
        $localisations = static::getContainer()->get(StockLocalisationService::class);
        $attendus = ['CONT3' => 156, 'LON' => 26, 'ORAN1' => 26, 'CONT2' => 25, 'ORAN2' => 52, 'ORAN3' => 26, 'ORAN4' => 26, 'CONT1' => 26, 'PCJ' => 52, 'VFO' => 0];
        $ids = [];
        foreach (array_keys($attendus) as $code) {
            $ids[$code] = (string) $localisations->creer('Localisation ' . $code, $code)->getId();
        }

        $this->client->loginUser($this->administrateur);
        foreach (['/gestion-stock/objets/nouveau', $this->fiche() . '/transferer'] as $adresse) {
            $listes = $this->rangementsProposes($adresse);
            foreach ($attendus as $code => $nombre) {
                $liste = $listes[$ids[$code]];
                static::assertSame('(aucun) Hors rangement NA', $liste[0], $code);
                static::assertCount($nombre + 1, $liste, $code);
            }
            static::assertSame('CONT3 / AA', $listes[$ids['CONT3']][1]);
            static::assertSame('CONT3 / FZ', array_last($listes[$ids['CONT3']]));
            static::assertSame('CONT2 / NB', $listes[$ids['CONT2']][1]);
            static::assertSame('PCJ / UZ', array_last($listes[$ids['PCJ']]));
        }
        static::assertSame('CONT1 / (aucun) Hors rangement NA', $this->rangementsProposes('/gestion-stock/objets')[$ids['CONT1']][0]);
    }

    public function testLeRangementNaNeSeModifiePasEtNEmpechePasLaSuppression(): void
    {
        $conteneur = static::getContainer();
        $localisation = $conteneur->get(StockLocalisationService::class)->creer('Longère', 'LON');
        $horsRangement = $conteneur->get(StockRangementRepository::class)->findOneByCodeEtLocalisation('NA', $localisation);
        static::assertNotNull($horsRangement);

        try {
            $conteneur->get(StockRangementService::class)->modifier($horsRangement, 'NA', null, null, null, false, $localisation, $this->administrateur);
            static::fail('Désactiver NA doit être refusé.');
        } catch (\InvalidArgumentException $e) {
            static::assertStringContainsString('hors rangement', $e->getMessage());
        }

        $conteneur->get(StockLocalisationService::class)->supprimer($localisation);
        static::assertNull($conteneur->get(EntityManagerInterface::class)->getRepository(StockLocalisation::class)->findOneBy(['code' => 'LON']));
    }

    public function testLeFiltreHorsRangementTrouveLesObjetsSansRangement(): void
    {
        $horsRangement = static::getContainer()->get(StockRangementRepository::class)->findOneBy(['code' => 'NA', 'localisation' => $this->objet->getLocalisation()]);
        static::assertNotNull($horsRangement);
        $this->client->loginUser($this->administrateur);
        $page = $this->client->request('GET', '/gestion-stock/objets?form[rangement]=' . $horsRangement->getId());
        static::assertStringContainsString('LOG-ACHAT1-R1', $page->filter('tbody')->text());
    }
}
