<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Entity\StockEmprunt;
use App\Entity\StockLocalisation;
use App\Entity\StockMouvement;
use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\User;
use App\Repository\StockEmpruntRepository;
use App\Service\StockAcces;
use App\Service\StockLocalisationService;
use App\Service\StockObjetService;
use App\Service\StockPanierService;
use App\Service\StockResponsableService;
use App\Service\StockRetourService;
use App\Service\StockTransfertService;
use App\Tests\Factory\UserFactory;
use App\Tests\Support\CompteStockTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Module « Gestion du stock » : rôles de localisation, traitement des demandes, retours et suppression d'un compte.
 */
#[Group('functional')]
final class GestionStockReglesTest extends WebTestCase
{
    use CompteStockTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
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

    private function compte(string $role): User
    {
        return $this->compteStock($role);
    }

    private function localisation(string $code): StockLocalisation
    {
        return $this->service(StockLocalisationService::class)->creer('Localisation ' . $code, $code);
    }

    private function objet(StockLocalisation $localisation, string $numero = 'LOG-T-1', int $nombre = 5): StockObjet
    {
        return $this->service(StockObjetService::class)->creer([
            'numero' => $numero,
            'nom' => 'Objet ' . $numero,
            'nature' => 'HRP',
            'localisation' => $localisation,
            'etat' => 'Bon état',
            'proprietaire' => 'Test',
            'nombre' => $nombre,
            'unite' => 'U',
            'empruntable' => true,
        ]);
    }

    private function demande(User $emprunteur, StockObjet $objet, int $quantite = 2): StockPanier
    {
        $paniers = $this->service(StockPanierService::class);
        $paniers->ajouter($emprunteur, $objet, $quantite);

        return $paniers->demander($emprunteur, [
            'nomEmprunteur' => 'Testeur',
            'telephone' => '0600000000',
            'dateRetourPrevue' => new \DateTimeImmutable('+5 days'),
            'memesRaisonEtLieu' => true,
            'raisonEmprunt' => 'Décor',
            'lieuUtilisation' => 'Taverne',
        ]);
    }

    private function dossierDe(StockPanier $demande): ?StockEmprunt
    {
        return $this->service(StockEmpruntRepository::class)->findOneByNumeroDossier((string) $demande->getNumeroDemande());
    }

    private function statutEnBase(StockPanier $demande): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT statut FROM stock_panier WHERE id = ?', [$demande->getId()]);
    }

    public function testSupprimerUneLocalisationRetireSesResponsables(): void
    {
        $localisation = $this->localisation('SUPPR');
        $this->localisation('AUTRE');
        $porteur = $this->compte('RESPONSABLE:SUPPR');
        $autre = $this->compte('RESPONSABLE:AUTRE');

        static::assertSame(1, $this->service(StockLocalisationService::class)->supprimer($localisation));
        static::assertSame([], StockAcces::localisationsConfiees($porteur));
        static::assertCount(1, StockAcces::localisationsConfiees($autre));
        $this->client->loginUser($porteur);
        $this->client->request('GET', '/gestion-stock');
        static::assertResponseRedirects('/access_denied');
    }

    /** Il faut le rôle ET la localisation : l'un sans l'autre ne donne rien. */
    public function testUneLocalisationSansLeRoleNeDonneAucunDroit(): void
    {
        $compte = $this->compte('ROLE_USER');
        $this->service(StockResponsableService::class)->affecter($this->localisation('SEULE'), $compte);
        $this->client->loginUser($compte);
        $this->client->request('GET', '/gestion-stock');
        static::assertResponseRedirects('/access_denied');
    }

    /** Page d'un utilisateur : une case par localisation sous le rôle. */
    public function testSousDroitsDansLaPageDeLUtilisateur(): void
    {
        $une = $this->localisation('UNE');
        $deux = $this->localisation('DEUX');
        $compte = $this->compte('RESPONSABLE:UNE');
        $this->client->loginUser($this->compte('ROLE_ADMIN'));
        $page = $this->client->request('GET', '/user/' . $compte->getId() . '/edit');
        static::assertResponseIsSuccessful();
        static::assertSame(['DEUX - Localisation DEUX', 'UNE - Localisation UNE'], $page->filter('.stock-localisations label')->each(static fn ($l): string => $l->text()));
        static::assertSame([(string) $une->getId()], $page->filter('.stock-localisations input[checked]')->extract(['value']));

        $enregistrer = function (array $roles, array $localisations) use ($compte): array {
            $formulaire = $this->client
                ->request('GET', '/user/' . $compte->getId() . '/edit')
                ->selectButton('Sauvegarder')
                ->form();
            $this->client->request('POST', $formulaire->getUri(), ['roles' => $roles, 'stock_localisations' => $localisations] + $formulaire->getPhpValues());
            static::assertResponseIsSuccessful();

            return $this->em()->getConnection()->fetchFirstColumn('SELECT l.code FROM stock_localisation_responsable r JOIN stock_localisation l ON l.id = r.localisation_id WHERE r.actif = 1 AND r.responsable_id = ? ORDER BY l.code', [$compte->getId()]);
        };
        $role = ['ROLE_STOCK_LOCALISATION'];
        static::assertSame(['DEUX', 'UNE'], $enregistrer($role, [(string) $une->getId(), (string) $deux->getId()]));
        static::assertSame(['DEUX'], $enregistrer($role, [(string) $deux->getId()]));
        static::assertSame(['UNE'], $enregistrer($role, [(string) $une->getId(), '999999']));
        static::assertSame([], $enregistrer(['ROLE_USER'], [(string) $une->getId()]));
    }

    public function testUnRoleSansLocalisationNeDonneAucunDroit(): void
    {
        $this->client->loginUser($this->compte('RESPONSABLE:FANTOME'));

        foreach (['/gestion-stock', '/gestion-stock/dossiers', '/gestion-stock/panier'] as $url) {
            $this->client->request('GET', $url);
            static::assertResponseRedirects('/access_denied', message: $url);
        }
    }

    public function testLeCodeNEstPasModifiable(): void
    {
        $id = $this->localisation('FIXE')->getId();
        $this->client->loginUser($this->compte('ROLE_STOCK_ADMIN'));

        $page = $this->client->request('GET', '/gestion-stock/localisations/' . $id . '/modifier');
        static::assertResponseIsSuccessful();
        static::assertNotNull($page->filter('input[name="form[code]"]')->attr('disabled'));

        $formulaire = $page->selectButton('Enregistrer')->form(['form[nom]' => 'Nouveau nom']);
        $valeurs = $formulaire->getPhpValues();
        $valeurs['form']['code'] = 'AUTRE';
        $this->client->request('POST', $formulaire->getUri(), $valeurs);
        static::assertResponseRedirects('/gestion-stock/localisations/' . $id);

        $ligne = $this->em()->getConnection()->fetchAssociative('SELECT code, nom FROM stock_localisation WHERE id = ?', [$id]);
        static::assertSame(['code' => 'FIXE', 'nom' => 'Nouveau nom'], $ligne);
    }

    public function testLeCodeAdminEstReserve(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->localisation('admin');
    }

    #[TestWith(['modifier'])]
    #[TestWith(['transferer'])]
    public function testLeResponsableNeModifieQueSaLocalisation(string $action): void
    {
        $sien = $this->objet($this->localisation('SIENNE'), 'LOG-SIENNE-1');
        $autre = $this->objet($this->localisation('AUTRE'), 'LOG-AUTRE-1');
        $this->client->loginUser($this->compte('RESPONSABLE:SIENNE'));

        $this->client->request('GET', '/gestion-stock/objets/' . $sien->getId() . '/' . $action);
        static::assertResponseIsSuccessful();
        $this->client->request('GET', '/gestion-stock/objets/' . $autre->getId());
        static::assertResponseIsSuccessful();
        static::assertSelectorNotExists('a[href$="/' . $action . '"]');
        $this->client->request('GET', '/gestion-stock/objets/' . $autre->getId() . '/' . $action);
        static::assertResponseRedirects('/access_denied');
    }

    public function testUneDemandeAccepteeNePeutPlusEtreRefusee(): void
    {
        $paniers = $this->service(StockPanierService::class);
        $logistique = $this->compte('ROLE_STOCK_ADMIN');
        $demande = $this->demande($this->compte('ROLE_SCENARISTE'), $this->objet($this->localisation('DEM')));

        $dossier = $paniers->accepter($demande, $logistique, '0');

        static::assertSame($demande->getNumeroDemande(), $dossier->getNumeroDossier());
        try {
            $paniers->refuser($demande, $logistique, 'Trop tard');
            static::fail('Le refus aurait dû être rejeté.');
        } catch (\InvalidArgumentException) {
            static::assertSame(StockPanier::STATUT_ACCEPTE, $this->statutEnBase($demande));
        }
    }

    /** Deux personnes traitent la même demande : la seconde a encore l'ancien statut en mémoire. */
    public function testLeStatutEstReluEnBaseAvantDAccepter(): void
    {
        $demande = $this->demande($this->compte('ROLE_SCENARISTE'), $this->objet($this->localisation('DEM')));
        $this->em()->getConnection()->executeStatement('UPDATE stock_panier SET statut = ? WHERE id = ?', [StockPanier::STATUT_REFUSE, $demande->getId()]);
        static::assertSame(StockPanier::STATUT_DEMANDE, $demande->getStatut());

        try {
            $this->service(StockPanierService::class)->accepter($demande, $this->compte('ROLE_STOCK_ADMIN'), '0');
            static::fail('L’acceptation aurait dû être rejetée.');
        } catch (\InvalidArgumentException) {
            static::assertNull($this->dossierDe($demande));
        }
    }

    /** Si la demande ne peut pas passer à « Accepté », le dossier n'est pas créé non plus. */
    public function testAccepterEstToutOuRien(): void
    {
        $demande = $this->demande($this->compte('ROLE_SCENARISTE'), $this->objet($this->localisation('DEM')));
        $panne = new class {
            public function preUpdate(PreUpdateEventArgs $evenement): void
            {
                if ($evenement->getObject() instanceof StockPanier) {
                    throw new \RuntimeException('Panne simulée');
                }
            }
        };
        $this->em()->getEventManager()->addEventListener(Events::preUpdate, $panne);

        try {
            $this->service(StockPanierService::class)->accepter($demande, $this->compte('ROLE_STOCK_ADMIN'), '0');
            static::fail('La panne simulée aurait dû remonter.');
        } catch (\RuntimeException) {
            $dossiers = $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM stock_emprunt WHERE numero_dossier = ?', [$demande->getNumeroDemande()]);
            static::assertSame(0, (int) $dossiers);
            static::assertSame(StockPanier::STATUT_DEMANDE, $this->statutEnBase($demande));
        } finally {
            $this->em()->getEventManager()->removeEventListener(Events::preUpdate, $panne);
        }
    }

    public function testUnRetourCompletClotureLeDossier(): void
    {
        $paniers = $this->service(StockPanierService::class);
        $logistique = $this->compte('ROLE_STOCK_ADMIN');
        $objet = $this->objet($this->localisation('DEM'));
        $demande = $this->demande($this->compte('ROLE_SCENARISTE'), $objet);
        $dossier = $paniers->accepter($demande, $logistique, '0');
        static::assertSame(3, $paniers->disponible($objet));

        $ligne = $dossier->getStockEmpruntObjets()->first();
        $this->service(StockRetourService::class)->enregistrerRetour($dossier, $logistique, [['empruntObjet' => $ligne, 'quantite' => 2, 'etatReception' => 'Bon état']]);

        static::assertSame('Clôturé', $dossier->getStatutDossier());
        static::assertSame(5, $paniers->disponible($objet));
        static::assertSame(StockPanierService::STATUT_RESTITUE, $paniers->statutAffiche($demande));
    }

    public function testSupprimerUnCompteGardeLHistorique(): void
    {
        $em = $this->em();
        $emprunteur = $this->compte('ROLE_SCENARISTE');
        $logistique = $this->compte('ROLE_STOCK_ADMIN');
        $depart = $this->localisation('DEPART');
        $objet = $this->objet($depart);
        $mouvement = $this->service(StockTransfertService::class)->transferer($objet, 5, $this->localisation('ARRIVEE'), null, $logistique, null, null);
        $demande = $this->demande($emprunteur, $objet);
        $dossier = $this->service(StockPanierService::class)->accepter($demande, $logistique, '0');
        $ids = [$mouvement->getId(), $demande->getId(), $dossier->getId()];

        $em->getConnection()->executeStatement('DELETE FROM user WHERE id IN (?, ?)', [$emprunteur->getId(), $logistique->getId()]);
        $em->clear();

        $mouvement = $em->find(StockMouvement::class, $ids[0]);
        $demande = $em->find(StockPanier::class, $ids[1]);
        $dossier = $em->find(StockEmprunt::class, $ids[2]);
        static::assertNotNull($mouvement);
        static::assertNotNull($demande);
        static::assertNotNull($dossier);
        static::assertNull($mouvement->getResponsable());
        static::assertNull($demande->getUtilisateur());
        static::assertNull($demande->getTraitePar());
        static::assertNull($dossier->getResponsablePretSortie());

        // Les pages restent lisibles sans ces comptes.
        $this->client->loginUser($this->compte('ROLE_STOCK_ADMIN'));
        foreach (['mouvements', 'dossiers', 'dossiers/' . $ids[2], 'dossiers/demandes/' . $ids[1]] as $page) {
            $this->client->request('GET', '/gestion-stock/' . $page);
            static::assertResponseIsSuccessful($page);
        }
    }

    #[TestWith(['RESPONSABLE:DEM', true])]
    #[TestWith(['ROLE_SCENARISTE', false])]
    public function testHistoriqueDesMouvementsReserveALaLogistique(string $role, bool $visible): void
    {
        $objet = $this->objet($this->localisation('DEM'));
        $this->client->loginUser($this->compte($role));
        $this->client->request('GET', '/gestion-stock/objets/' . $objet->getId());

        static::assertResponseIsSuccessful();
        static::assertSame($visible, str_contains((string) $this->client->getResponse()->getContent(), 'Historique des mouvements'));
    }

    /** La recherche est sous le bouton « Filtres », hors du panneau, et se combine avec les filtres. */
    public function testRechercheSousLesFiltres(): void
    {
        $une = $this->localisation('UNE');
        $this->objet($une, 'LOG-UNE-1');
        $this->objet($une, 'LOG-UNE-2');
        $this->objet($this->localisation('DEUX'), 'LOG-DEUX-1');
        $this->client->loginUser($this->compte('ROLE_STOCK_ADMIN'));
        $page = $this->client->request('GET', '/gestion-stock/objets');
        static::assertCount(1, $page->filter('.gs-recherche input[name="form[q]"]'));
        static::assertCount(0, $page->filter('details input[name="form[q]"], input[name="form[proprietaire]"]'));
        static::assertNotContains('Propriétaire', $page->filter('th')->each(static fn ($t): string => $t->text()));

        $numeros = fn (string $q, string $localisation): array => $this->client
            ->submit($this->client->request('GET', '/gestion-stock/objets')->selectButton('Rechercher')->form(['form[q]' => $q, 'form[localisation]' => $localisation]))
            ->filter('td[data-label="Numéro"]')
            ->each(static fn ($t): string => $t->text());
        static::assertSame(['LOG-DEUX-1', 'LOG-UNE-1'], $numeros('-1', ''));
        static::assertNull($this->client->getCrawler()->filter('details.gs-filtres')->attr('open'));
        static::assertSame(['LOG-UNE-1'], $numeros('-1', (string) $une->getId()));

        $page = $this->client->click($this->client->getCrawler()->selectLink('Effacer')->link());
        static::assertSame(['LOG-UNE-1', 'LOG-UNE-2'], $page->filter('td[data-label="Numéro"]')->each(static fn ($t): string => $t->text()));
    }

    /**
     * Sur la page : la caution est obligatoire, et son moyen de paiement dès qu'elle dépasse 0 €.
     *
     * @param list<string|null>|null $attendu caution et moyen de paiement enregistrés, null si c'est refusé
     */
    #[TestWith(['', '', null])]
    #[TestWith(['abc', '', null])]
    #[TestWith(['-5', 'Chèque', null])]
    #[TestWith(['50', '', null])]
    #[TestWith(['50', 'Bitcoin', null])]
    #[TestWith(['0', '', ['0.00', null]])]
    #[TestWith(['0', 'Chèque', ['0.00', null]])]
    #[TestWith(['50,5', 'Chèque', ['50.50', 'Chèque']])]
    public function testLaCautionEstObligatoirePourAccepter(string $montant, string $mode, ?array $attendu): void
    {
        $demande = $this->demande($this->compte('ROLE_SCENARISTE'), $this->objet($this->localisation('DEM')));
        $this->client->loginUser($this->compte('RESPONSABLE:DEM'));
        $page = $this->client->request('GET', '/gestion-stock/dossiers/demandes/' . $demande->getId());
        static::assertNotNull($page->filter('input[name="caution"]')->attr('required'));
        $formulaire = $page->filter('#gs-accept-dlg form')->form();
        $this->client->request('POST', $formulaire->getUri(), ['caution' => $montant, 'mode' => $mode] + $formulaire->getPhpValues());

        $dossier = $this->em()->getConnection()->fetchNumeric('SELECT montant_caution, mode_paiement_caution FROM stock_emprunt WHERE numero_dossier = ?', [$demande->getNumeroDemande()]);
        static::assertSame($attendu ?? false, $dossier);
        static::assertSame(null === $attendu ? 'Demandé' : 'Accepté', $this->statutEnBase($demande));
    }

    /** Plusieurs unités : une quantité par état. Caution, retenue, responsable et commentaires. Un refus garde la saisie à l'écran. */
    public function testRetourDePlusieursUnites(): void
    {
        [$ligneId, $objetId, $dossierId] = $this->dossierARendre(5, '50');
        $adresse = '/gestion-stock/dossiers/' . $dossierId . '/retour';
        $q = 'form[q_' . $ligneId;
        $commentaire = 'form[commentaire_' . $ligneId . ']';
        $connexion = $this->em()->getConnection();
        $fiche = static fn (): array|false => $connexion->fetchNumeric('SELECT etat, commentaire, nombre FROM stock_objet WHERE id = ?', [$objetId]);

        $page = $this->client->click(
            $this->client
                ->request('GET', '/gestion-stock/dossiers/' . $dossierId)
                ->selectLink('Enregistrer le retour')
                ->link(),
        );
        static::assertSame('celui.qui.saisit', $page->filter('#form_responsable')->attr('value'));
        static::assertStringContainsString('Montant de la caution : 50,00 €', $page->filter('.gs')->text());
        static::assertCount(0, $page->filter('[name="form[montantCaution]"]'));
        static::assertSame('Espèces', $page->filter('#form_modePaiementCaution option[selected]')->attr('value'));
        static::assertCount(0, $page->filter('#form_etat_' . $ligneId));

        $refus = [
            'retenue plus grande que la caution' => ['form[montantRetenu]' => '60', $q . '_0]' => '1'],
            'caution sans moyen de paiement' => ['form[modePaiementCaution]' => '', $q . '_0]' => '1'],
            'commentaire sans quantité' => [$commentaire => 'Vu'],
            'quantité trop grande' => [$q . '_0]' => '2', $q . '_1]' => '1', $commentaire => 'Trop'],
        ];
        foreach ($refus as $cas => $saisie) {
            $page = $this->client->submit($this->client->request('GET', $adresse)->selectButton('Enregistrer le retour')->form($saisie));
            static::assertCount(1, $page->selectButton('Enregistrer le retour'), $cas);
            static::assertSame($saisie[$commentaire] ?? '', trim($page->filter('#form_commentaire_' . $ligneId)->text()), $cas);
            static::assertSame(['Bon état', 'Fragile', 5], $fiche(), $cas);
            static::assertSame('Espèces', $connexion->fetchOne('SELECT mode_paiement_caution FROM stock_emprunt WHERE id = ?', [$dossierId]), $cas);
        }

        // Tout revient, dans deux états, reçu par une personne sans compte. L'état de la fiche ne change pas.
        // Un montant de caution ajouté à la main dans l'envoi est refusé.
        $formulaire = $this->client
            ->request('GET', $adresse)
            ->selectButton('Enregistrer le retour')
            ->form([
                'form[modePaiementCaution]' => 'Chèque',
                'form[montantRetenu]' => '12.5',
                $q . '_1]' => '1',
                $q . '_4]' => '1',
                $commentaire => 'Vitre fendue',
                'form[responsable]' => 'Camille Sanscompte',
            ]);
        $valeurs = $formulaire->getPhpValues();
        $valeurs['form']['montantCaution'] = '999';
        $this->client->request('POST', $adresse, $valeurs);
        static::assertSame(['Bon état', 'Fragile', 5], $fiche());
        $this->client->submit($formulaire);
        $page = $this->client->followRedirect();
        static::assertSame(['Camille Sanscompte'], $page->filter('td[data-label="Responsable"]')->each(static fn ($t): string => $t->text()));
        static::assertSame(['Bon état', "Fragile\n" . date('d/m/Y') . ' : Vitre fendue', 4], $fiche());
        static::assertSame(
            ['Clôturé', '50.00', 'Chèque', '12.50', 'Partielle'],
            $connexion->fetchNumeric('SELECT statut_dossier, montant_caution, mode_paiement_caution, montant_retenu, caution_rendue FROM stock_emprunt WHERE id = ?', [$dossierId]),
        );
        static::assertSame(1, (int) $connexion->fetchOne("SELECT COUNT(*) FROM stock_historique WHERE objet_id = ? AND action = 'Modification'", [$objetId]));
    }

    /** Une seule unité : une liste d'états, vide au départ, et l'état d'origine en lecture seule. La fiche prend l'état choisi. */
    public function testRetourDUneSeuleUnite(): void
    {
        [$ligneId, $objetId, $dossierId] = $this->dossierARendre(1);
        $page = $this->client->request('GET', '/gestion-stock/dossiers/' . $dossierId . '/retour');
        static::assertCount(0, $page->filter('input[name^="form[q_"]'));
        static::assertCount(0, $page->filter('#form_etat_' . $ligneId . ' option[selected]'));
        static::assertStringContainsString('État d’origine : Bon état', $page->filter('.gs')->text());
        static::assertStringContainsString('Montant de la caution : 0,00 €', $page->filter('.gs')->text());
        static::assertCount(0, $page->filter('#form_montantRetenu, #form_modePaiementCaution'));

        $page = $this->client->submit($page->selectButton('Enregistrer le retour')->form());
        static::assertStringContainsString('au moins un objet rendu', $page->filter('.gs')->text());
        $this->client->submit($page->selectButton('Enregistrer le retour')->form(['form[etat_' . $ligneId . ']' => 'Abîmé réparable']));
        static::assertResponseRedirects('/gestion-stock/dossiers/' . $dossierId);
        static::assertSame(
            ['Abîmé réparable', 'Fragile', 1, 'Clôturé'],
            $this->em()->getConnection()->fetchNumeric('SELECT o.etat, o.commentaire, o.nombre, e.statut_dossier FROM stock_objet o, stock_emprunt e WHERE o.id = ? AND e.id = ?', [
                $objetId,
                $dossierId,
            ]),
        );
    }

    /**
     * Dossier à rendre, ouvert par un responsable connecté : deux unités si le stock le permet, sinon une.
     *
     * @return array{int, int, int} ligne, objet, dossier
     */
    private function dossierARendre(int $stock, string $caution = '0'): array
    {
        $objet = $this->objet($this->localisation('DEM'), nombre: $stock);
        $objet->setCommentaire('Fragile');
        $paniers = $this->service(StockPanierService::class);
        $emprunteur = $this->compte('ROLE_SCENARISTE');
        $demande = $this->demande($emprunteur, $objet, min(2, $stock));
        $dossier = $paniers->accepter($demande, $this->compte('ROLE_STOCK_ADMIN'), $caution, 'Espèces');
        $ligne = $dossier->getStockEmpruntObjets()->first();
        static::assertNotFalse($ligne);
        $ids = [(int) $ligne->getId(), (int) $objet->getId(), (int) $dossier->getId()];
        $this->em()->clear();
        $this->client->loginUser($this->compteStock('RESPONSABLE:DEM', ['username' => 'celui.qui.saisit']));

        return $ids;
    }
}
