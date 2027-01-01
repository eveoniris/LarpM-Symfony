<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\StockRangement;
use App\Entity\User;
use App\Repository\StockRangementRepository;
use App\Service\StockLocalisationService;
use App\Service\StockObjetService;
use App\Service\StockPanierService;
use App\Service\StockTagService;
use App\Tests\Factory\UserFactory;
use App\Tests\Support\CompteStockTrait;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * API /api/stock : droits par rôle, lecture et gestion.
 */
#[Group('functional')]
final class ApiStockTest extends WebTestCase
{
    use CompteStockTrait;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private KernelBrowser $client;

    private StockLocalisation $longere;

    private StockLocalisation $village;

    private StockObjet $objet;

    private string $jeton = '';

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $localisations = static::getContainer()->get(StockLocalisationService::class);
        $this->longere = $localisations->creer('Longère', 'LON');
        $this->village = $localisations->creer('Village', 'VFO');
        $this->objet = static::getContainer()
            ->get(StockObjetService::class)
            ->creer([
                'numero' => 'LOG-LON-LA001',
                'nom' => 'Table',
                'nature' => 'HRP',
                'localisation' => $this->longere,
                'rangement' => $this->rangement('LA'),
                'etat' => 'Bon état',
                'proprietaire' => 'Test',
                'nombre' => 5,
                'unite' => 'U',
                'empruntable' => true,
                'prixAchat' => '12.50',
            ]);
    }

    private function rangement(string $code): StockRangement
    {
        $rangement = static::getContainer()->get(StockRangementRepository::class)->findOneByCodeEtLocalisation($code, $this->longere);
        static::assertNotNull($rangement);

        return $rangement;
    }

    private function connecter(string $role): User
    {
        $compte = $this->compteStock($role);
        static::getContainer()->get(RequestStack::class)->push(Request::create('/'));
        $this->jeton = static::getContainer()->get(JWTTokenManagerInterface::class)->create($compte);

        return $compte;
    }

    /**
     * @param array<string, mixed>|string|null $corps
     *
     * @return array<string, mixed>
     */
    private function appel(string $methode, string $adresse, int $statut, array|string|null $corps = null): array
    {
        $entetes = ['CONTENT_TYPE' => 'application/json'];
        if ('' !== $this->jeton) {
            $entetes['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->jeton;
        }
        $this->client->request($methode, '/api/stock/' . $adresse, [], [], $entetes, is_array($corps) ? json_encode((object) $corps, JSON_THROW_ON_ERROR) : $corps);
        $contenu = (string) $this->client->getResponse()->getContent();
        static::assertSame($statut, $this->client->getResponse()->getStatusCode(), $methode . ' ' . $adresse . ' : ' . substr($contenu, 0, 400));
        $donnees = json_decode($contenu, true);

        return is_array($donnees) ? $donnees : [];
    }

    private function demande(): StockPanier
    {
        $emprunteur = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
        $paniers = static::getContainer()->get(StockPanierService::class);
        $paniers->ajouter($emprunteur, $this->objet, 3);

        return $paniers->demander($emprunteur, [
            'nomEmprunteur' => 'Testeur',
            'adresse' => '1 rue secrète',
            'telephone' => '0600000000',
            'pieceIdentite' => 'PIECE-SECRETE',
            'dateRetourPrevue' => new \DateTimeImmutable('+5 days'),
            'memesRaisonEtLieu' => true,
            'raisonEmprunt' => 'Décor',
            'lieuUtilisation' => 'Taverne',
        ]);
    }

    /** @return iterable<string, array{string, string, int, int, int, int}> adresse, puis statut attendu : sans rôle, scénariste, responsable LON, administrateur */
    public static function lectures(): iterable
    {
        foreach (['referentiel', 'objets', 'objets/{objet}'] as $adresse) {
            yield $adresse => ['GET', $adresse, 403, 200, 200, 200];
        }
        foreach (['objets/{objet}/historique', 'mouvements', 'localisations', 'localisations/{village}/rangements', 'emprunts'] as $adresse) {
            yield $adresse => ['GET', $adresse, 403, 403, 200, 200];
        }
        yield 'photo absente' => ['GET', 'objets/{objet}/photo', 403, 404, 404, 404];
        yield 'facture absente' => ['GET', 'objets/{objet}/facture', 403, 403, 404, 404];
        // Corps vide : 422 (ou 200 sans changement) prouve que le contrôle des droits est passé.
        yield 'créer un objet' => ['POST', 'objets', 403, 422, 422, 422];
        yield 'modifier un objet' => ['PATCH', 'objets/{objet}', 403, 403, 200, 200];
        yield 'transférer un objet' => ['POST', 'objets/{objet}/transfert', 403, 403, 422, 422];
        yield 'photo' => ['POST', 'objets/{objet}/photo', 403, 403, 422, 422];
        yield 'créer un rangement chez soi' => ['POST', 'localisations/{longere}/rangements', 403, 403, 422, 422];
        yield 'créer un rangement ailleurs' => ['POST', 'localisations/{village}/rangements', 403, 403, 403, 422];
        yield 'modifier un rangement' => ['PATCH', 'rangements/{rangement}', 403, 403, 200, 200];
        foreach (['panier', 'panier/instances', 'panier/demandes'] as $adresse) {
            yield $adresse => ['GET', $adresse, 403, 200, 200, 200];
        }
        yield 'ajouter au panier' => ['POST', 'panier/lignes', 403, 422, 422, 422];
        yield 'envoyer le panier' => ['POST', 'panier/envoyer', 403, 422, 422, 422];
        yield 'vider le panier' => ['DELETE', 'panier', 403, 200, 200, 200];
        foreach (['dossiers/0/retours', 'demandes/0/accepter', 'demandes/0/refuser'] as $adresse) {
            yield $adresse => ['POST', $adresse, 403, 403, 404, 404];
        }
    }

    #[DataProvider('lectures')]
    public function testDroits(string $methode, string $adresse, int $sansRole, int $scenariste, int $responsable, int $administrateur): void
    {
        $adresse = strtr($adresse, [
            '{objet}' => (string) $this->objet->getId(),
            '{longere}' => (string) $this->longere->getId(),
            '{village}' => (string) $this->village->getId(),
            '{rangement}' => (string) $this->rangement('LA')->getId(),
        ]);
        $corps = 'GET' === $methode ? null : [];
        $this->appel($methode, $adresse, 401, $corps);
        foreach (['ROLE_USER' => $sansRole, 'ROLE_SCENARISTE' => $scenariste, 'RESPONSABLE:LON' => $responsable, 'ROLE_STOCK_ADMIN' => $administrateur] as $role => $statut) {
            $this->connecter($role);
            $this->appel($methode, $adresse, $statut, $corps);
        }
        // Ancien module, application tierce, et rôle d'une localisation qui n'existe pas : aucun droit.
        foreach (['ROLE_STOCK', 'ROLE_API_ADMIN', 'RESPONSABLE:INCONNU'] as $role) {
            $this->connecter($role);
            $this->appel($methode, $adresse, 403, $corps);
        }
    }

    public function testLePrixNEstVisibleQueParLaLogistique(): void
    {
        $this->connecter('ROLE_SCENARISTE');
        $fiche = $this->appel('GET', 'objets/' . $this->objet->getId(), 200);
        static::assertArrayNotHasKey('achat', $fiche);
        static::assertFalse($fiche['modifiable']);
        static::assertSame(['id' => $this->longere->getId(), 'code' => 'LON', 'nom' => 'Longère'], $fiche['localisation']);
        $this->appel('GET', 'objets/0', 404);

        $this->connecter('RESPONSABLE:VFO');
        $fiche = $this->appel('GET', 'objets/' . $this->objet->getId(), 200);
        static::assertSame(12.5, $fiche['achat']['prix']);
        static::assertFalse($fiche['modifiable']);
        $this->appel('PATCH', 'objets/' . $this->objet->getId(), 403, ['nom' => 'Volé']);

        // Un refus du site lui-même est aussi en JSON.
        $this->connecter('ROLE_USER');
        $this->appel('GET', 'objets', 403);
        static::assertJson((string) $this->client->getResponse()->getContent());
    }

    public function testRechercheDObjets(): void
    {
        $this->connecter('ROLE_SCENARISTE');
        $page = $this->appel('GET', 'objets?q=table&localisation=' . $this->longere->getId(), 200);
        static::assertSame([1, 25, 1], [$page['page'], $page['limit'], $page['total']]);
        static::assertSame(['LOG-LON-LA001', 'En stock', 5], [$page['items'][0]['numero'], $page['items'][0]['statut'], $page['items'][0]['disponible']]);
        static::assertSame(0, $this->appel('GET', 'objets?localisation=' . $this->village->getId(), 200)['total']);
        static::assertStringContainsString('localisation', $this->appel('GET', 'objets?localisation=999999', 422)['error']);
    }

    public function testCreerPuisModifierUnObjet(): void
    {
        $etiquette = static::getContainer()->get(StockTagService::class)->creer('Tente', famille: 'Logistique');
        $this->connecter('RESPONSABLE:LON');
        $corps = [
            'type' => 'OBJ',
            'localisation' => $this->longere->getId(),
            'rangement' => $this->rangement('LB')->getId(),
            'nom' => 'Lanterne',
            'proprietaire' => 'Eveoniris',
            'largeur' => 12.5,
            'date_achat' => '2026-01-31',
            'prix_achat' => 20,
            'etiquettes' => [$etiquette->getId()],
        ];
        $fiche = $this->appel('POST', 'objets', 201, $corps);
        static::assertSame('OBJ-LON-LB001', $fiche['numero']);
        static::assertSame([12.5, 20.0], [(float) $fiche['caracteristiques']['largeur'], (float) $fiche['achat']['prix']]);
        static::assertSame('Tente', $fiche['etiquettes'][0]['nom']);
        static::assertSame('OBJ-LON-LB002', $this->appel('POST', 'objets', 201, $corps)['numero']);
        unset($corps['rangement']);
        static::assertSame('OBJ-LON-NA001', $this->appel('POST', 'objets', 201, $corps)['numero']);
        $this->appel('POST', 'objets', 403, ['localisation' => $this->village->getId()] + $corps);

        $adresse = 'objets/' . $fiche['id'];
        $modifiee = $this->appel('PATCH', $adresse, 200, ['nombre' => 4, 'largeur' => null]);
        static::assertSame([4, null, 'Lanterne', 'Tente'], [$modifiee['nombre'], $modifiee['caracteristiques']['largeur'], $modifiee['nom'], $modifiee['etiquettes'][0]['nom']]);
        static::assertSame([], $this->appel('PATCH', $adresse, 200, ['etiquettes' => []])['etiquettes']);

        $types = array_column($this->appel('GET', $adresse . '/historique', 200)['items'], 'type');
        static::assertSame(['Modification', 'Modification', 'Création'], $types);
    }

    /** @return iterable<string, array{array<string, mixed>|string, int, string}> */
    public static function donneesRefusees(): iterable
    {
        yield 'pas du JSON' => ['{', 400, 'JSON'];
        yield 'liste' => ['[1]', 400, 'JSON'];
        yield 'champ inconnu' => [['couleurs' => 'Noir'], 422, 'couleurs'];
        yield 'nombre en texte' => [['nombre' => '4'], 422, 'nombre'];
        yield 'nombre vide' => [['nombre' => null], 422, 'quantité'];
        yield 'nom vide' => [['nom' => ' '], 422, 'nom'];
        yield 'nom trop long' => [['nom' => str_repeat('a', 101)], 422, 'nom'];
        yield 'couleur hors liste' => [['couleur' => 'Fluo'], 422, 'couleur'];
        yield 'date impossible' => [['date_achat' => '2026-02-31'], 422, 'date_achat'];
        yield 'date future' => [['date_achat' => '2999-01-01'], 422, 'date_achat'];
        yield 'prix négatif' => [['prix_achat' => -1], 422, 'prix_achat'];
        yield 'empruntable vide' => [['empruntable' => null], 422, 'empruntable'];
        yield 'étiquette inconnue' => [['etiquettes' => [999_999]], 422, ''];
        yield 'étiquettes mal formées' => [['etiquettes' => 'Tente'], 422, 'etiquettes'];
        yield 'localisation' => [['localisation' => 1], 422, 'localisation'];
    }

    /** @param array<string, mixed>|string $corps */
    #[DataProvider('donneesRefusees')]
    public function testUneDonneeRefuseeNeChangeRien(array|string $corps, int $statut, string $extrait): void
    {
        $this->connecter('ROLE_STOCK_ADMIN');
        $avant = $this->appel('GET', 'objets/' . $this->objet->getId(), 200);
        $erreur = $this->appel('PATCH', 'objets/' . $this->objet->getId(), $statut, $corps)['error'];
        static::assertIsString($erreur);
        static::assertStringContainsString($extrait, $erreur);
        static::assertSame($avant, $this->appel('GET', 'objets/' . $this->objet->getId(), 200));
    }

    public function testTransfertPartielEtMouvements(): void
    {
        $this->connecter('RESPONSABLE:LON');
        $adresse = 'objets/' . $this->objet->getId() . '/transfert';
        $this->appel('POST', $adresse, 422, ['quantite' => 9, 'localisation' => $this->village->getId()]);
        $arrivee = $this->appel('POST', $adresse, 200, ['quantite' => 2, 'localisation' => $this->village->getId(), 'nouveau_numero' => 'LOG-VFO-NA001']);
        static::assertSame(['LOG-VFO-NA001', 2, 'VFO', 'NA'], [$arrivee['numero'], $arrivee['nombre'], $arrivee['localisation']['code'], $arrivee['rangement']['code']]);
        static::assertSame(3, $this->appel('GET', 'objets/' . $this->objet->getId(), 200)['nombre']);

        $mouvements = $this->appel('GET', 'mouvements?type=Transfert', 200);
        static::assertSame([1, 2], [$mouvements['total'], $mouvements['items'][0]['transfert']['quantite']]);
        $this->appel('GET', 'mouvements?du=hier', 422);
    }

    public function testPhoto(): void
    {
        $this->connecter('RESPONSABLE:LON');
        $chemin = sys_get_temp_dir() . '/api' . bin2hex(random_bytes(6)) . '.png';
        file_put_contents($chemin, (string) base64_decode(self::PNG, strict: true));
        $adresse = '/api/stock/objets/' . $this->objet->getId() . '/photo';
        $entete = ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->jeton];
        $this->client->request('POST', $adresse, [], ['photo' => new UploadedFile($chemin, 'photo.png', test: true)], $entete);
        static::assertResponseIsSuccessful();
        $this->client->request('GET', $adresse, [], [], $entete);
        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'image/png');
    }

    public function testRangements(): void
    {
        $this->connecter('RESPONSABLE:LON');
        $liste = $this->appel('GET', 'localisations/' . $this->longere->getId() . '/rangements', 200)['items'];
        static::assertSame(['NA', 'LA', 1], [$liste[0]['code'], $liste[1]['code'], $liste[1]['objets']]);

        $adresse = 'rangements/' . $this->rangement('LA')->getId();
        $this->appel('PATCH', $adresse, 200, ['type' => 'Caisse', 'couleur' => 'Rouge']);
        $rangement = $this->appel('PATCH', $adresse, 200, ['couleur' => null, 'commentaire' => 'Bougies']);
        static::assertSame(['Caisse', null, 'Bougies', 1], [$rangement['type'], $rangement['couleur'], $rangement['commentaire'], $rangement['objets']]);
        $this->appel('PATCH', $adresse, 422, ['type' => 'Tonneau']);
        static::assertSame('V1', $this->appel('POST', 'localisations/' . $this->longere->getId() . '/rangements', 201, ['code' => 'v1'])['code']);
        $this->appel('POST', 'localisations/' . $this->longere->getId() . '/rangements', 422, ['code' => 'V1']);
    }

    public function testDeLaDemandeAuRetour(): void
    {
        $demande = $this->demande();
        // Un responsable traite les emprunts de tout le stock, comme sur le site.
        $this->connecter('RESPONSABLE:VFO');
        $ligne = $this->appel('GET', 'emprunts', 200)['items'][0];
        static::assertSame(['demande', $demande->getId(), 'Demandé'], [$ligne['type'], $ligne['id'], $ligne['statut']]);

        $adresse = 'demandes/' . $demande->getId();
        $fiche = $this->appel('GET', $adresse, 200);
        static::assertSame([3, 5], [$fiche['lignes'][0]['quantite'], $fiche['lignes'][0]['disponible']]);
        static::assertStringNotContainsString('secr', strtolower((string) $this->client->getResponse()->getContent()));

        $this->appel('POST', $adresse . '/accepter', 422, []);
        static::assertStringContainsString('caution', $this->appel('POST', $adresse . '/accepter', 422, ['presence_responsable' => true])['error']);
        $dossier = $this->appel('POST', $adresse . '/accepter', 201, ['presence_responsable' => true, 'caution' => 0]);
        static::assertStringNotContainsString('secr', strtolower((string) $this->client->getResponse()->getContent()));
        $this->appel('POST', $adresse . '/refuser', 422, ['motif' => 'Trop tard']);

        $retours = 'dossiers/' . $dossier['id'] . '/retours';
        $idLigne = $dossier['lignes'][0]['id'];
        $this->appel('POST', $retours, 422, ['lignes' => []]);
        $this->appel('POST', $retours, 422, ['lignes' => [['ligne' => $idLigne, 'quantite' => 4, 'etat' => 'Bon état']]]);
        static::assertStringContainsString('lignes[0].quantite', $this->appel('POST', $retours, 422, ['lignes' => [['ligne' => $idLigne, 'quantite' => '1', 'etat' => 'Bon état']]])['error']);
        $rendu = [
            ['ligne' => $idLigne, 'quantite' => 1, 'etat' => 'Bon état', 'commentaire' => 'À nettoyer'],
            ['ligne' => $idLigne, 'quantite' => 1, 'etat' => 'Perdu'],
        ];
        $this->appel('POST', $retours, 422, ['lignes' => $rendu, 'montant_retenu' => 5]);
        $apres = $this->appel('POST', $retours, 201, ['lignes' => $rendu, 'responsable' => 'Camille Sanscompte', 'montant_retenu' => 0]);
        static::assertSame(1, $apres['lignes'][0]['restante']);
        $objet = $this->appel('GET', 'objets/' . $this->objet->getId(), 200);
        static::assertSame([4, 1, 3], [$objet['nombre'], $objet['emprunte'], $objet['disponible']]);
        static::assertSame(['Bon état', date('d/m/Y') . ' : À nettoyer'], [$objet['etat'], $objet['commentaire']]);
    }

    public function testRefuserUneDemande(): void
    {
        $demande = $this->demande();
        $this->connecter('ROLE_STOCK_ADMIN');
        $this->appel('POST', 'demandes/' . $demande->getId() . '/refuser', 422, []);
        $refus = $this->appel('POST', 'demandes/' . $demande->getId() . '/refuser', 200, ['motif' => 'Déjà réservé']);
        static::assertSame(['Refusé', 'Déjà réservé'], [$refus['statut'], $refus['motif_refus']]);
    }

    public function testUnPanierNonEnvoyeResteInvisible(): void
    {
        $emprunteur = UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]);
        static::getContainer()->get(StockPanierService::class)->ajouter($emprunteur, $this->objet, 1);
        $id = static::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT id FROM stock_panier WHERE utilisateur_id = ?', [$emprunteur->getId()]);
        $this->connecter('ROLE_STOCK_ADMIN');
        $this->appel('GET', 'demandes/' . $id, 404);
    }

    #[TestWith(['ROLE_SCENARISTE', false])]
    #[TestWith(['RESPONSABLE:LON', true])]
    public function testReferentiel(string $role, bool $logistique): void
    {
        $this->connecter($role);
        $referentiel = $this->appel('GET', 'referentiel', 200);
        static::assertSame(['administrer' => false, 'logistique' => $logistique, 'emprunter' => true], $referentiel['droits']);
        static::assertContains('Centimètre', $referentiel['unites']);
    }

    public function testDocumentation(): void
    {
        $this->client->request('GET', '/api/doc.json');
        static::assertResponseIsSuccessful();
        $doc = json_decode((string) $this->client->getResponse()->getContent(), true);
        static::assertIsArray($doc);
        $chemins = array_filter(array_keys($doc['paths']), static fn (int|string $chemin): bool => str_starts_with((string) $chemin, '/api/stock/'));
        static::assertCount(25, $chemins);
        foreach ($chemins as $chemin) {
            foreach ($doc['paths'][$chemin] as $methode => $operation) {
                static::assertNotEmpty($operation['summary'] ?? null, $methode . ' ' . $chemin);
                static::assertArrayHasKey('403', $operation['responses'], $methode . ' ' . $chemin);
            }
        }
    }

    public function testUnScenaristeEmprunteAvecLePanier(): void
    {
        $second = static::getContainer()
            ->get(StockObjetService::class)
            ->creer([
                'numero' => 'LOG-LON-LA002',
                'nom' => 'Banc',
                'nature' => 'HRP',
                'localisation' => $this->longere,
                'etat' => 'Bon état',
                'proprietaire' => 'Test',
                'nombre' => 2,
                'unite' => 'U',
                'empruntable' => true,
            ]);
        $this->connecter('ROLE_SCENARISTE');
        $this->appel('POST', 'panier/lignes', 422, ['objet' => $this->objet->getId(), 'quantite' => 6]);
        $this->appel('POST', 'panier/lignes', 201, ['objet' => $this->objet->getId()]);
        $this->appel('POST', 'panier/lignes', 201, ['objet' => $this->objet->getId(), 'quantite' => 1]);
        $lignes = $this->appel('POST', 'panier/lignes', 201, ['objet' => $second->getId()])['lignes'];
        static::assertSame([2, 1], array_column($lignes, 'quantite'));
        static::assertSame(3, $this->appel('PATCH', 'panier/lignes/' . $lignes[0]['id'], 200, ['quantite' => 3])['lignes'][0]['quantite']);

        // Le panier et les demandes d'un autre sont invisibles.
        $emprunteur = $this->jeton;
        $this->connecter('ROLE_SCENARISTE');
        static::assertSame([], $this->appel('GET', 'panier', 200)['lignes']);
        $this->appel('PATCH', 'panier/lignes/' . $lignes[0]['id'], 404, ['quantite' => 1]);
        $this->appel('DELETE', 'panier/lignes/' . $lignes[0]['id'], 404);
        $autre = $this->jeton;
        $this->jeton = $emprunteur;

        $envoi = ['telephone' => '0600000000', 'date_retour_prevue' => (new \DateTimeImmutable('+5 days'))->format('Y-m-d')];
        $this->appel('POST', 'panier/envoyer', 422, $envoi);
        static::assertStringContainsString('royaume', $this->appel('POST', 'panier/envoyer', 422, $envoi + ['raison' => 'Décor', 'lieu' => 'Taverne', 'royaume' => 'Inconnu'])['error']);
        $details = [
            ['ligne' => $lignes[0]['id'], 'raison' => 'Repas', 'lieu' => 'Taverne'],
            ['ligne' => $lignes[1]['id'], 'raison' => 'Repos', 'lieu' => 'Camp'],
        ];
        $demande = $this->appel('POST', 'panier/envoyer', 201, $envoi + ['meme_raison_et_lieu' => false, 'lignes' => $details]);
        static::assertSame(['Demandé', ['Repas', 'Repos'], ['Taverne', 'Camp']], [$demande['statut'], array_column($demande['lignes'], 'raison'), array_column($demande['lignes'], 'lieu')]);
        static::assertNotEmpty($demande['emprunteur']['nom']);
        static::assertSame([], $this->appel('GET', 'panier', 200)['lignes']);
        $this->appel('DELETE', 'panier/lignes/' . $lignes[0]['id'], 404);

        $adresse = 'panier/demandes/' . $demande['id'];
        $this->jeton = $autre;
        $this->appel('GET', $adresse, 404);
        $this->appel('POST', $adresse . '/annuler', 404);
        $this->jeton = $emprunteur;
        static::assertSame([$demande['id']], array_column($this->appel('GET', 'panier/demandes', 200)['items'], 'id'));
        static::assertSame('Annulé', $this->appel('POST', $adresse . '/annuler', 200)['statut']);
        $this->appel('POST', $adresse . '/annuler', 422);
    }

    public function testRetirerEtViderLePanier(): void
    {
        $this->connecter('ROLE_SCENARISTE');
        $ligne = $this->appel('POST', 'panier/lignes', 201, ['objet' => $this->objet->getId()])['lignes'][0];
        static::assertSame([], $this->appel('DELETE', 'panier/lignes/' . $ligne['id'], 200)['lignes']);
        $this->appel('POST', 'panier/lignes', 201, ['objet' => $this->objet->getId()]);
        static::assertSame([], $this->appel('DELETE', 'panier', 200)['lignes']);
    }
}
