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
use App\Service\StockRetourService;
use App\Service\StockTransfertService;
use App\Tests\Factory\UserFactory;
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
        return UserFactory::createOne(['roles' => [$role]]);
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

    private function demande(User $emprunteur, StockObjet $objet): StockPanier
    {
        $paniers = $this->service(StockPanierService::class);
        $paniers->ajouter($emprunteur, $objet, 2);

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

    public function testSupprimerUneLocalisationRetireSonRole(): void
    {
        $localisation = $this->localisation('SUPPR');
        $porteur = $this->compte('ROLE_STOCK_SUPPR');
        $autre = $this->compte('ROLE_STOCK_SUPPR2');

        static::assertSame(1, $this->service(StockLocalisationService::class)->supprimer($localisation));
        static::assertNotContains('ROLE_STOCK_SUPPR', $porteur->getRoles());
        static::assertContains('ROLE_STOCK_SUPPR2', $autre->getRoles());
    }

    public function testUnRoleSansLocalisationNeDonneAucunDroit(): void
    {
        $this->client->loginUser($this->compte('ROLE_STOCK_FANTOME'));

        foreach (['/gestion-stock', '/gestion-stock/dossiers', '/gestion-stock/panier'] as $url) {
            $this->client->request('GET', $url);
            static::assertResponseRedirects('/access_denied', message: $url);
        }
    }

    public function testRecreerUnCodeNeRedonnePasLesDroits(): void
    {
        $ancien = $this->compte('ROLE_STOCK_RETOUR');
        $this->localisation('RETOUR');

        static::assertNotContains('ROLE_STOCK_RETOUR', $ancien->getRoles());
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

    /** Une panne de base ne doit pas ressembler à « aucune localisation » : les rôles seraient effacés à l'enregistrement. */
    public function testUnePanneNeCachePasLesRoles(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willThrowException(new \RuntimeException('Base indisponible'));

        $this->expectExceptionMessage('Base indisponible');
        StockAcces::rolesLocalisations($em);
    }

    #[TestWith(['modifier'])]
    #[TestWith(['transferer'])]
    public function testLeResponsableNeModifieQueSaLocalisation(string $action): void
    {
        $sien = $this->objet($this->localisation('SIENNE'), 'LOG-SIENNE-1');
        $autre = $this->objet($this->localisation('AUTRE'), 'LOG-AUTRE-1');
        $this->client->loginUser($this->compte('ROLE_STOCK_SIENNE'));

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

        $dossier = $paniers->accepter($demande, $logistique);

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
            $this->service(StockPanierService::class)->accepter($demande, $this->compte('ROLE_STOCK_ADMIN'));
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
            $this->service(StockPanierService::class)->accepter($demande, $this->compte('ROLE_STOCK_ADMIN'));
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
        $dossier = $paniers->accepter($demande, $logistique);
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
        $dossier = $this->service(StockPanierService::class)->accepter($demande, $logistique);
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

    #[TestWith(['ROLE_STOCK_DEM', true])]
    #[TestWith(['ROLE_SCENARISTE', false])]
    public function testHistoriqueDesMouvementsReserveALaLogistique(string $role, bool $visible): void
    {
        $objet = $this->objet($this->localisation('DEM'));
        $this->client->loginUser($this->compte($role));
        $this->client->request('GET', '/gestion-stock/objets/' . $objet->getId());

        static::assertResponseIsSuccessful();
        static::assertSame($visible, str_contains((string) $this->client->getResponse()->getContent(), 'Historique des mouvements'));
    }
}
