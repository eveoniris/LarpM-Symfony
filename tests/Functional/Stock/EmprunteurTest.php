<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock;

use App\Entity\SecondaryGroup;
use App\Entity\SecondaryGroupType;
use App\Entity\StockEmprunt;
use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\User;
use App\Service\Rgpd\AnonymisationService;
use App\Service\Rgpd\EmpruntsStockService;
use App\Service\Rgpd\ExportDonneesService;
use App\Service\StockDossierService;
use App\Service\StockLocalisationService;
use App\Service\StockObjetService;
use App\Service\StockPanierService;
use App\Service\StockPersonneService;
use App\Service\StockRetourService;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Support\CompteStockTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Emprunteurs : recherche des utilisateurs, informations du compte par défaut, trace des suppressions, effacement (RGPD).
 */
#[Group('functional')]
class EmprunteurTest extends WebTestCase
{
    use CompteStockTrait;

    private KernelBrowser $client;
    private StockObjet $objet;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $localisation = $this->service(StockLocalisationService::class)->creer('Longère', 'LON');
        $this->objet = $this->service(StockObjetService::class)->creer([
            'numero' => 'LOG-LON-1',
            'nom' => 'Lanterne',
            'nature' => 'HRP',
            'localisation' => $localisation,
            'etat' => 'Bon état',
            'proprietaire' => 'Test',
            'nombre' => 5,
            'unite' => 'U',
            'empruntable' => true,
        ]);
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

    private function base(): Connection
    {
        return $this->service(EntityManagerInterface::class)->getConnection();
    }

    private function personne(string $prenom, string $nom, string $pseudo, string $role = 'ROLE_USER', ?string $telephone = null): User
    {
        return $this->compteStock($role, ['username' => $pseudo, 'etatCivil' => EtatCivilFactory::createOne(['prenom' => $prenom, 'nom' => $nom]
            + (null === $telephone ? [] : ['telephone' => $telephone]))]);
    }

    private function demande(User $utilisateur, ?string $nom = null, int $quantite = 1): StockPanier
    {
        $paniers = $this->service(StockPanierService::class);
        $paniers->ajouter($utilisateur, $this->objet, $quantite);

        return $paniers->demander($utilisateur, [
            'nomEmprunteur' => $nom ?? StockPersonneService::nom($utilisateur),
            'telephone' => '0601020304',
            'email' => 'emprunteur@example.org',
            'adresse' => '1 rue du Test',
            'pieceIdentite' => 'CNI 123',
            'dateRetourPrevue' => new \DateTimeImmutable('+5 days'),
            'memesRaisonEtLieu' => true,
            'raisonEmprunt' => 'Décor',
            'lieuUtilisation' => 'Taverne',
            'commentaire' => 'Appeler Camille',
        ]);
    }

    private function dossierCloture(User $utilisateur, ?string $nom = null): StockEmprunt
    {
        $logistique = $this->compteStock('ROLE_STOCK_ADMIN');
        $dossier = $this->service(StockPanierService::class)->accepter($this->demande($utilisateur, $nom), $logistique, '0');
        $this->service(StockDossierService::class)->changerResponsableSortie($dossier, 'Camille Sanscompte');
        $this->service(StockRetourService::class)->enregistrerRetour(
            $dossier,
            $logistique,
            [['empruntObjet' => $dossier->getStockEmpruntObjets()->first(), 'quantite' => 1, 'etatReception' => 'Bon état']],
            null,
            'Camille Sanscompte',
        );
        static::assertSame('Clôturé', $dossier->getStatutDossier());

        return $dossier;
    }

    /** @param list<string> $attendu */
    #[TestWith(['jea', ['Jean-Marc Aubert', 'Jeanne Martin']])]
    #[TestWith(['MAR', ['Jean-Marc Aubert', 'Paul Dupont-Marin', 'Jeanne Martin', 'marmotte']])]
    #[TestWith(['martin jea', ['Jeanne Martin']])]
    #[TestWith(['jeanne m', ['Jeanne Martin']])]
    #[TestWith(['dup', ['Paul Dupont-Marin', 'Luc Dupuis (luc1)', 'Luc Dupuis (luc2)']])]
    #[TestWith(['upuis', []])]
    #[TestWith(['%%', []])]
    #[TestWith(['j', []])]
    public function testRechercheDesUtilisateurs(string $saisie, array $attendu): void
    {
        $this->personne('Jean-Marc', 'Aubert', 'jm');
        $this->personne('Jeanne', 'Martin', 'jeannot', telephone: '0699999999');
        $this->personne('Paul', 'Dupont-Marin', 'paul');
        $this->personne('Luc', 'Dupuis', 'luc1');
        $this->personne('Luc', 'Dupuis', 'luc2');
        $this->compteStock('ROLE_USER', ['username' => 'marmotte']);
        $this->compteStock('ROLE_USER', ['username' => 'marchand', 'isEnabled' => false]);

        $this->client->loginUser($this->compteStock('ROLE_SCENARISTE', ['username' => 'zz']));
        $this->client->request('GET', '/gestion-stock/personnes', ['q' => $saisie]);
        static::assertResponseIsSuccessful();
        $noms = json_decode((string) $this->client->getResponse()->getContent(), associative: true);
        static::assertIsArray($noms);
        static::assertEqualsCanonicalizing($attendu, $noms);
    }

    public function testLaRechercheEstReserveeAuModule(): void
    {
        $this->client->loginUser($this->compteStock('ROLE_USER'));
        $this->client->request('GET', '/gestion-stock/personnes', ['q' => 'ab']);
        static::assertResponseRedirects('/access_denied');
    }

    public function testUnHomonymeEstReconnuGraceASonPseudo(): void
    {
        $this->personne('Luc', 'Dupuis', 'luc1');
        $second = $this->personne('Luc', 'Dupuis', 'luc2');
        $personnes = $this->service(StockPersonneService::class);
        static::assertNull($personnes->reconnaitre('Luc Dupuis'));
        static::assertNull($personnes->reconnaitre('Autre Nom (luc2)'));
        static::assertSame($second->getId(), $personnes->reconnaitre('Luc Dupuis (luc2)')?->getId());
        static::assertSame('Luc Dupuis', $personnes->emprunteur('Luc Dupuis (luc2)', null)['nom'] ?? null);
        static::assertSame($second->getId(), $personnes->emprunteur('luc dupuis', $second)['compte']?->getId());
    }

    public function testLePanierProposeLesInformationsDuCompte(): void
    {
        $scenariste = $this->personne('Anne', 'Lefevre', 'anne', 'ROLE_SCENARISTE', '0611223344');
        $autre = $this->personne('Jeanne', 'Martin', 'jeannot');
        $essais = [
            ['Anne Lefevre',       $scenariste],
            ['Jeanne Martin',      $autre],
            ['Camille Sanscompte', null],
        ];
        foreach ($essais as [$nom, $compte]) {
            $em = $this->service(EntityManagerInterface::class);
            $this->service(StockPanierService::class)->ajouter($em->find(User::class, $scenariste->getId()) ?? $scenariste, $em->find(StockObjet::class, $this->objet->getId()) ?? $this->objet, 1);
            $this->client->loginUser($scenariste);
            $page = $this->client->request('GET', '/gestion-stock/panier/valider');
            static::assertSame('Anne Lefevre', $page->filter('#form_nomEmprunteur')->attr('value'));
            static::assertSame('0611223344', $page->filter('#form_telephone')->attr('value'));
            static::assertSame($scenariste->getEmail(), $page->filter('#form_email')->attr('value'));
            static::assertCount(1, $page->filter('#gs-rappel'));
            $this->client->submit($page->selectButton('Envoyer la demande à la logistique')->form([
                'form[nomEmprunteur]' => $nom,
                'form[dateRetourPrevue]' => (new \DateTimeImmutable('+5 days'))->format('Y-m-d'),
                'form[raisonEmprunt]' => 'Décor',
                'form[lieuUtilisation]' => 'Taverne',
            ]));
            static::assertResponseStatusCodeSame(303);
            static::assertSame(
                [$nom, $compte?->getId()],
                $this->base()->fetchNumeric('SELECT nom_emprunteur, emprunteur_id FROM stock_panier WHERE numero_demande IS NOT NULL ORDER BY id DESC LIMIT 1'),
            );
        }
    }

    public function testLesGroupesSecretsNeSontJamaisProposes(): void
    {
        $type = new SecondaryGroupType();
        $type->setLabel('Test');
        $this->service(EntityManagerInterface::class)->persist($type);
        foreach (['Guilde connue' => false, 'Cercle caché' => true] as $nom => $secret) {
            $groupe = new SecondaryGroup();
            $groupe->setLabel($nom);
            $groupe->setSecret($secret);
            $groupe->setSecondaryGroupType($type);
            $this->service(EntityManagerInterface::class)->persist($groupe);
        }
        $this->service(EntityManagerInterface::class)->flush();
        static::assertSame(['Guilde connue'], $this->service(StockPanierService::class)->instancesDuRoyaume()['transverse']);
    }

    public function testQuantitesDemandeesAffichees(): void
    {
        $this->demande($this->compteStock('ROLE_SCENARISTE'), quantite: 3);
        $demande = $this->demande($this->compteStock('ROLE_SCENARISTE'), quantite: 1);
        $this->client->loginUser($this->compteStock('ROLE_STOCK_ADMIN'));
        $colonne = fn (string $adresse): string => trim((string) preg_replace('/\s+/', ' ', $this->client->request('GET', $adresse)->filter('td[data-label="Disponible"]')->text()));
        static::assertSame('5 (dont 4 demandées)', $colonne('/gestion-stock/objets'));
        // Sur une demande : seulement celles des autres.
        static::assertSame('5 (dont 3 demandées)', $colonne('/gestion-stock/dossiers/demandes/' . $demande->getId()));
    }

    public function testResponsableDeSortieFigeApresLaCloture(): void
    {
        $dossier = $this->dossierCloture($this->compteStock('ROLE_SCENARISTE'));
        $this->client->loginUser($this->compteStock('ROLE_STOCK_ADMIN'));
        static::assertCount(0, $this->client->request('GET', '/gestion-stock/dossiers/' . $dossier->getId())->selectLink('Modifier le responsable de sortie'));
        $this->client->request('GET', '/gestion-stock/dossiers/' . $dossier->getId() . '/responsable-sortie');
        static::assertResponseRedirects('/gestion-stock/dossiers/' . $dossier->getId());
        $this->expectExceptionMessage('clôturé');
        $this->service(StockDossierService::class)->changerResponsableSortie($this->service(EntityManagerInterface::class)->find(StockEmprunt::class, $dossier->getId()) ?? $dossier, 'Autre Personne');
    }

    /** La trace dit qui, quand, quel dossier et quels objets, sans garder les coordonnées de l'emprunteur. */
    public function testTraceDUneSuppressionSansCoordonnees(): void
    {
        $dossier = $this->dossierCloture($this->compteStock('ROLE_SCENARISTE'));
        $demande = $this->demande($this->compteStock('ROLE_SCENARISTE'));
        $admin = $this->compteStock('ROLE_STOCK_ADMIN');
        $this->base()->executeStatement('DELETE FROM log_action');
        $this->client->loginUser($admin);
        foreach (['/gestion-stock/dossiers/' . $dossier->getId(), '/gestion-stock/dossiers/demandes/' . $demande->getId()] as $adresse) {
            $jeton = $this->client->request('GET', $adresse)->filter('form[action$="/supprimer"] input[name="_token"]')->attr('value');
            $this->client->request('POST', $adresse . '/supprimer', ['_token' => $jeton]);
            static::assertResponseRedirects('/gestion-stock/dossiers');
        }

        $traces = $this->base()->fetchAllAssociative('SELECT user_id, type, data FROM log_action ORDER BY id');
        static::assertCount(2, $traces);
        foreach ([$dossier->getNumeroDossier(), $demande->getNumeroDemande()] as $i => $numero) {
            static::assertSame([$admin->getId(), 'entity_delete'], [(int) $traces[$i]['user_id'], $traces[$i]['type']]);
            $texte = (string) $traces[$i]['data'];
            $trace = json_decode($texte, associative: true)['snapshot'];
            static::assertSame([$numero, ['LOG-LON-1' => 1]], [$trace['numero'], $trace['objets']]);
            foreach (['0601020304', 'example.org', 'rue du Test', 'CNI', 'Camille'] as $donnee) {
                static::assertStringNotContainsString($donnee, $texte);
            }
        }
    }

    /**
     * @param string|null $manifestation dernière activité du compte emprunteur, null s'il n'a pas de compte
     */
    #[TestWith(['-13 months', '-13 months', true])]
    #[TestWith(['-13 months', '-11 months', false])]
    #[TestWith(['-11 months', '-3 years', false])]
    #[TestWith(['-13 months', null, true])]
    #[TestWith(['-11 months', null, false])]
    public function testEffacementDesCoordonnees(string $cloture, ?string $manifestation, bool $efface): void
    {
        $compte = $this->personne('Anne', 'Lefevre', 'anne', 'ROLE_SCENARISTE');
        $dossier = $this->dossierCloture($compte, null === $manifestation ? 'Camille Sanscompte' : null);
        $ouvert = $this->service(StockPanierService::class)->accepter($this->demande($compte), $compte, '0');
        $base = $this->base();
        $base->executeStatement('UPDATE stock_emprunt SET date_cloture = ? WHERE id = ?', [(new \DateTimeImmutable($cloture))->format('Y-m-d'), $dossier->getId()]);
        $base->executeStatement('UPDATE user SET derniere_manifestation_at = ? WHERE id = ?', [(new \DateTimeImmutable($manifestation ?? 'now'))->format('Y-m-d H:i:s'), $compte->getId()]);
        $lire = static fn (): array => [
            (array) $base->fetchNumeric('SELECT nom_emprunteur, telephone, email, adresse, commentaire, responsable_sortie_nom, emprunteur_id FROM stock_emprunt WHERE id = ?', [$dossier->getId()]),
            (array) $base->fetchNumeric('SELECT nom_emprunteur, telephone, email, adresse, commentaire, utilisateur_id, emprunteur_id FROM stock_panier WHERE emprunt_id = ?', [$dossier->getId()]),
            [$base->fetchOne('SELECT responsable_nom FROM stock_retour WHERE emprunt_id = ?', [$dossier->getId()])],
        ];
        $avant = $lire();

        $purge = $this->service(EmpruntsStockService::class);
        $simulation = $purge->purger(new \DateTimeImmutable(), false);
        static::assertSame($avant, $lire());
        static::assertSame($efface ? [1, 1] : [0, 0], [$simulation['demandes'], $simulation['dossiers']]);

        static::assertSame($simulation, $purge->purger(new \DateTimeImmutable(), true));
        $nom = EmpruntsStockService::ANONYME;
        $attendu = $avant;
        if ('-13 months' === $cloture) {
            $attendu[0][5] = $nom;
            $attendu[2] = [$nom];
        }
        if ($efface) {
            $attendu[0] = [$nom, '—', null, null, null, $nom, null];
            $attendu[1] = [$nom, '—', null, null, null, null === $manifestation ? $compte->getId() : null, null];
        }
        static::assertSame($attendu, $lire());
        // La pièce d'identité part un mois après la clôture ; un dossier ouvert garde tout.
        static::assertNull($base->fetchOne('SELECT piece_identite FROM stock_emprunt WHERE id = ?', [$dossier->getId()]));
        static::assertSame(['Anne Lefevre', 'CNI 123', '0601020304'], $base->fetchNumeric('SELECT nom_emprunteur, piece_identite, telephone FROM stock_emprunt WHERE id = ?', [$ouvert->getId()]));
        static::assertSame(['demandes' => 0, 'dossiers' => 0, 'pieces_identite' => 0, 'responsables' => 0], $purge->purger(new \DateTimeImmutable(), true));
    }

    /** La fin d'un litige, et non le retour des objets, fait partir le délai. */
    public function testLeDelaiPartDeLaFinDuLitige(): void
    {
        $dossier = $this->service(StockPanierService::class)->accepter($this->demande($this->compteStock('ROLE_SCENARISTE')), $this->compteStock('ROLE_STOCK_ADMIN'), '0');
        $dossiers = $this->service(StockDossierService::class);
        $dossiers->modifier($dossier, ['statutDossier' => 'Litige']);
        $this->service(StockRetourService::class)->enregistrerRetour($dossier, $this->compteStock('ROLE_STOCK_ADMIN'), [
            ['empruntObjet' => $dossier->getStockEmpruntObjets()->first(), 'quantite' => 1, 'etatReception' => 'Bon état'],
        ]);
        static::assertSame(['Litige', null], [$dossier->getStatutDossier(), $dossier->getDateCloture()]);
        $dossiers->modifier($dossier, ['statutDossier' => 'Clôturé']);
        static::assertSame(date('Y-m-d'), $dossier->getDateCloture()?->format('Y-m-d'));
    }

    public function testNomLibreDUnResponsableDAchat(): void
    {
        $base = $this->base();
        $base->executeStatement("UPDATE stock_objet SET responsable_achat_nom = 'Camille Sanscompte' WHERE id = ?", [$this->objet->getId()]);
        $purge = $this->service(EmpruntsStockService::class);
        static::assertSame(0, $purge->purger(new \DateTimeImmutable(), true)['responsables']);
        static::assertSame(1, $purge->purger(new \DateTimeImmutable('+13 months'), true)['responsables']);
        static::assertNull($base->fetchOne('SELECT responsable_achat_nom FROM stock_objet WHERE id = ?', [$this->objet->getId()]));
    }

    public function testDemandeDeSuppressionEtExportDuCompte(): void
    {
        $compte = $this->personne('Anne', 'Lefevre', 'anne', 'ROLE_SCENARISTE');
        $this->dossierCloture($compte);
        $this->demande($compte);
        $export = $this->service(ExportDonneesService::class)->collecter((int) $compte->getId());
        static::assertSame(['Clôturé', 'Demandé'], array_column($export['emprunts_materiel'], 'statut'));

        $rapport = $this->service(AnonymisationService::class)->executer((int) $compte->getId(), \App\Enum\DonneesBloc::cases());
        $lignes = array_column($rapport, 'detail', 'bloc');
        static::assertSame('Coordonnées de 2 emprunt(s) de matériel', $lignes['emprunts_materiel'] ?? null);
    }

    public function testCommandeDEffacement(): void
    {
        $commande = new CommandTester((new \Symfony\Bundle\FrameworkBundle\Console\Application($this->client->getKernel()))->find('app:stock:purger-emprunts'));
        static::assertSame(0, $commande->execute([]));
        static::assertStringContainsString('SIMULATION', $commande->getDisplay());
        static::assertSame(0, $commande->execute(['--apply' => true]));
        static::assertStringContainsString('APPLIQUÉ', $commande->getDisplay());
    }
}
