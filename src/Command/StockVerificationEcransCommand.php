<?php

declare(strict_types=1);

namespace App\Command;

use App\Controller\GestionStock\AccueilController;
use App\Controller\GestionStock\EmpruntController;
use App\Controller\GestionStock\LocalisationController;
use App\Controller\GestionStock\MouvementController;
use App\Controller\GestionStock\CsvController;
use App\Controller\GestionStock\DossierDemandeController;
use App\Controller\GestionStock\ObjetController;
use App\Controller\GestionStock\PanierController;
use App\Controller\GestionStock\RangementController;
use App\Controller\GestionStock\SuppressionController;
use App\Controller\GestionStock\TagController;
use App\Entity\StockEmprunt;
use App\Entity\User;
use App\Service\StockDossierService;
use App\Service\StockLocalisationService;
use App\Service\StockObjetService;
use App\Service\StockPanierService;
use App\Service\StockRangementService;
use App\Service\StockAcces;
use App\Service\StockResponsableService;
use App\Service\StockTagService;
use App\Service\StockTransfertService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[AsCommand(name: 'app:stock:verifier-ecrans', description: 'Affiche chaque écran « Gestion du stock » en interne (sans navigateur) pour détecter les erreurs. Rien n’est conservé.')]
final class StockVerificationEcransCommand extends Command
{
    use StockTestGestionTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RequestStack $pile,
        private readonly TokenStorageInterface $jetons,
        private readonly AuthorizationCheckerInterface $autorisation,
        private readonly AccueilController $accueil,
        private readonly ObjetController $objetCtrl,
        private readonly TagController $tagCtrl,
        private readonly LocalisationController $locCtrl,
        private readonly RangementController $rangementCtrl,
        private readonly EmpruntController $empruntCtrl,
        private readonly MouvementController $mouvementCtrl,
        private readonly CsvController $csvCtrl,
        private readonly SuppressionController $suppressionCtrl,
        private readonly PanierController $panierCtrl,
        private readonly DossierDemandeController $dossierDemandeCtrl,
        private readonly StockPanierService $paniers,
        private readonly StockTagService $tags,
        private readonly StockLocalisationService $localisations,
        private readonly StockRangementService $rangements,
        private readonly StockResponsableService $responsables,
        private readonly StockObjetService $objets,
        private readonly StockDossierService $dossiers,
        private readonly StockTransfertService $transferts,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $utilisateur = $this->em->getRepository(User::class)->findOneBy([]);
        if (!$utilisateur instanceof User) {
            $io->error('Aucun utilisateur en base : impossible de tester les écrans.');

            return 1;
        }

        $controleurs = [
            AccueilController::class => $this->accueil,
            ObjetController::class => $this->objetCtrl,
            TagController::class => $this->tagCtrl,
            LocalisationController::class => $this->locCtrl,
            RangementController::class => $this->rangementCtrl,
            EmpruntController::class => $this->empruntCtrl,
            MouvementController::class => $this->mouvementCtrl,
            CsvController::class => $this->csvCtrl,
            SuppressionController::class => $this->suppressionCtrl,
            PanierController::class => $this->panierCtrl,
            DossierDemandeController::class => $this->dossierDemandeCtrl,
        ];
        $session = new Session(new MockArraySessionStorage());
        $requete = Request::create('/gestion-stock');
        $requete->setSession($session);
        $pile = $this->pile;
        $pile->push($requete);
        $jetons = $this->jetons;
        $jetons->setToken(new UsernamePasswordToken($utilisateur, 'main', array_merge($utilisateur->getRoles(), ['ROLE_STOCK_ADMIN'])));

        $this->demarrer($this->em);
        try {
            $donnees = $this->preparer($utilisateur);
            $io->section('Affichage des écrans');

            $pages = [
                ['Accueil', AccueilController::class, 'accueil', []],
                ['Liste des objets', ObjetController::class, 'liste', [$requete]],
                ['Nouvel objet', ObjetController::class, 'nouveau', [$requete]],
                ['Fiche objet', ObjetController::class, 'fiche', [$requete, $donnees['objet']]],
                ['Modifier objet', ObjetController::class, 'modifier', [$requete, $donnees['objet']]],
                ['Transférer objet', ObjetController::class, 'transferer', [$requete, $donnees['objet']]],
                ['Liste des étiquettes', TagController::class, 'liste', [new Request()]],
                ['Nouvelle étiquette', TagController::class, 'nouveau', [$requete]],
                ['Modifier étiquette', TagController::class, 'modifier', [$requete, $donnees['tag']]],
                ['Liste des localisations', LocalisationController::class, 'liste', []],
                ['Nouvelle localisation', LocalisationController::class, 'nouveau', [$requete]],
                ['Fiche localisation', LocalisationController::class, 'fiche', [$donnees['loc']]],
                ['Modifier localisation', LocalisationController::class, 'modifier', [$requete, $donnees['loc']]],
                ['Nouveau rangement', RangementController::class, 'nouveau', [$requete, $donnees['loc']]],
                ['Modifier rangement', RangementController::class, 'modifier', [$requete, $donnees['rg']]],
                ['Liste des rangements', RangementController::class, 'liste', [$requete]],
                ['Ajouter un responsable', LocalisationController::class, 'ajouterResponsable', [$requete, $donnees['loc']]],
                ['Liste des dossiers', EmpruntController::class, 'liste', [$requete]],
                ['Nouveau dossier', EmpruntController::class, 'nouveau', [$requete]],
                ['Fiche dossier', EmpruntController::class, 'fiche', [$donnees['dossier']]],
                ['Modifier dossier', EmpruntController::class, 'modifier', [$requete, $donnees['dossier']]],
                ['Ajouter des objets au dossier', EmpruntController::class, 'ajouter', [$requete, $donnees['dossier']]],
                ['Retour d’un dossier', EmpruntController::class, 'retour', [$requete, $donnees['dossier']]],
                ['Responsable de sortie du dossier', EmpruntController::class, 'responsableSortie', [$requete, $donnees['dossier']]],
                ['Import et export CSV', CsvController::class, 'page', []],
                ['Choix des objets à exporter', CsvController::class, 'choisirObjets', []],
                ['Suppression en masse', SuppressionController::class, 'choisir', []],
                ['Liste des mouvements', MouvementController::class, 'liste', [$requete]],
            ];

            foreach ($pages as [$nom, $classe, $methode, $arguments]) {
                $this->afficherPage($io, $controleurs, $nom, $classe, $methode, $arguments);
            }

            // Droits selon le rôle : administrateur du stock, responsable de localisation, scénariste, sans rôle.
            $codeLoc = (string) $donnees['loc']->getCode();
            $objetLoc = $donnees['objet'];
            $autreLoc = $this->localisations->creer('Droits ' . $codeLoc, 'zg' . strtolower(substr($codeLoc, -4)));
            $utilisateurResponsable = StockAcces::localisationsConfiees($utilisateur);
            if (!in_array($donnees['loc'], $utilisateurResponsable, true)) {
                $this->responsables->affecter($donnees['loc'], $utilisateur);
            }
            $accord = static fn (bool $droit): string => $droit ? 'accordée' : 'refusée';
            $cas = [
                ['Administrateur du stock', ['ROLE_STOCK_ADMIN'], ['STOCK_ADMIN' => true, 'STOCK_LOGISTIQUE' => true, 'STOCK_LIRE' => true, 'STOCK_EMPRUNTER' => true], true, true],
                [
                    'Responsable de la localisation',
                    [StockAcces::ROLE_LOCALISATION],
                    ['STOCK_ADMIN' => false, 'STOCK_LOGISTIQUE' => true, 'STOCK_LIRE' => true, 'STOCK_EMPRUNTER' => true],
                    true,
                    false,
                ],
                ['Scénariste', ['ROLE_SCENARISTE'], ['STOCK_ADMIN' => false, 'STOCK_LOGISTIQUE' => false, 'STOCK_LIRE' => true, 'STOCK_EMPRUNTER' => true], false, false],
                ['Ancien rôle ROLE_STOCK (ancien module)', ['ROLE_STOCK'], ['STOCK_ADMIN' => false, 'STOCK_LOGISTIQUE' => false, 'STOCK_LIRE' => false, 'STOCK_EMPRUNTER' => false], false, false],
            ];
            foreach ($cas as [$nom, $roles, $attendus, $modifieSien, $modifieAutre]) {
                $jetons->setToken(new UsernamePasswordToken($utilisateur, 'main', $roles));
                foreach ($attendus as $attribut => $attendu) {
                    $this->verifier($io, $attendu === $this->autorisation->isGranted($attribut), $nom . ' : ' . $attribut . ' ' . ($attendu ? 'accordé' : 'refusé'));
                }
                $this->verifier($io, $modifieSien === $this->autorisation->isGranted('STOCK_MODIFIER', $objetLoc), $nom . ' : modification d’un objet de sa localisation ' . $accord($modifieSien));
                $this->verifier($io, $modifieAutre === $this->autorisation->isGranted('STOCK_MODIFIER', $autreLoc), $nom . ' : modification d’une autre localisation ' . $accord($modifieAutre));
            }

            // Affichage des écrans de lecture avec les droits réduits (les gabarits ne doivent pas planter).
            foreach ([['Responsable de localisation', [StockAcces::ROLE_LOCALISATION]], ['Scénariste', ['ROLE_SCENARISTE']]] as [$nomRole, $rolesTest]) {
                $jetons->setToken(new UsernamePasswordToken($utilisateur, 'main', $rolesTest));
                $lectures = [
                    ['Accueil', AccueilController::class, 'accueil', []],
                    ['Liste des objets', ObjetController::class, 'liste', [$requete]],
                    ['Fiche objet', ObjetController::class, 'fiche', [$requete, $donnees['objet']]],
                    ['Liste des étiquettes', TagController::class, 'liste', [new Request()]],
                    ['Panier d’emprunt', PanierController::class, 'voir', []],
                ];
                foreach ($lectures as [$nom, $classe, $methode, $arguments]) {
                    $this->afficherPage($io, $controleurs, $nomRole . ' : ' . $nom, $classe, $methode, $arguments);
                }
            }
            $jetons->setToken(new UsernamePasswordToken($utilisateur, 'main', array_merge($utilisateur->getRoles(), ['ROLE_STOCK_ADMIN'])));

            // Panier d'emprunt : un objet est mis dans le panier, puis la demande est envoyée.
            $this->paniers->ajouter($utilisateur, $donnees['objet'], 1);
            $panierPages = [
                ['Panier d’emprunt', PanierController::class, 'voir', []],
                ['Valider le panier', PanierController::class, 'valider', [$requete]],
            ];
            foreach ($panierPages as [$nom, $classe, $methode, $arguments]) {
                $this->afficherPage($io, $controleurs, $nom, $classe, $methode, $arguments);
            }
            $demande = $this->paniers->demander($utilisateur, [
                'nomEmprunteur' => 'Testeur',
                'telephone' => '0600000000',
                'dateRetourPrevue' => new \DateTimeImmutable('+5 days'),
                'memesRaisonEtLieu' => true,
                'raisonEmprunt' => 'Test',
                'lieuUtilisation' => 'Ici',
            ]);
            $demandePages = [
                ['Demande (vue emprunteur)', PanierController::class, 'demande', [$demande]],
                ['Liste des dossiers (avec demandes)', EmpruntController::class, 'liste', [$requete]],
                ['Dossier demandé (vue logistique)', DossierDemandeController::class, 'fiche', [$demande]],
            ];
            foreach ($demandePages as [$nom, $classe, $methode, $arguments]) {
                $this->afficherPage($io, $controleurs, $nom, $classe, $methode, $arguments);
            }
        } catch (\Throwable $e) {
            $this->verifier($io, false, 'Préparation des écrans impossible', $e::class . ' : ' . $e->getMessage());
        } finally {
            $jetons->setToken(null);
        }

        return $this->terminer($this->em, $io);
    }

    /**
     * @return array<string, mixed>
     */
    private function preparer(User $utilisateur): array
    {
        $s = strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $loc = $this->localisations->creer('Écran ' . $s, 'ze' . $s);
        $rg = $this->rangements->creer($loc, 'e1');
        $tag = $this->tags->creer('ZZ Écran ' . $s);
        $this->responsables->affecter($loc, $utilisateur);
        $objet = $this->objets->creer([
            'numero' => 'LOG-ZE' . $s . '-E0001',
            'nom' => 'Objet écran',
            'nature' => 'HRP',
            'localisation' => $loc,
            'rangement' => $rg,
            'etat' => 'Bon état',
            'proprietaire' => 'Test',
            'nombre' => 5,
            'unite' => 'U',
            'empruntable' => true,
        ], [(int) $tag->getId()]);
        $autre = $this->localisations->creer('Écran bis ' . $s, 'zf' . $s);
        $this->transferts->transferer($objet, 1, $autre, null, $utilisateur, 'LOG-ZF' . $s . '-E0002');

        $emprunt = (new StockEmprunt())->setDateEmprunt(new \DateTimeImmutable('today'));
        $emprunt
            ->setNumeroDossier('ZE-' . $s)
            ->setNomEmprunteur('Testeur')
            ->setTelephone('0600000000')
            ->setRaisonEmprunt('Test')
            ->setLieuUtilisation('Ici')
            ->setMontantCaution('10.00');
        $dossier = $this->dossiers->creerDossier($emprunt, $utilisateur, [['objet' => $objet, 'quantite' => 2]]);

        return compact('loc', 'rg', 'tag', 'objet', 'dossier');
    }

    /**
     * @param array<class-string, object> $controleurs
     * @param list<mixed>                 $arguments
     */
    private function afficherPage(SymfonyStyle $io, array $controleurs, string $nom, string $classe, string $methode, array $arguments): void
    {
        try {
            $controleur = $controleurs[$classe];
            // Les actions reçoivent un identifiant (int), pas l'objet : on convertit.
            $arguments = array_map(static fn ($a) => is_object($a) && method_exists($a, 'getId') && !$a instanceof Request ? (int) $a->getId() : $a, $arguments);
            $reponse = $controleur->$methode(...$arguments);

            if (!$reponse instanceof Response) {
                $this->verifier($io, false, $nom, 'l’action n’a pas renvoyé de réponse');

                return;
            }

            $ok = 200 === $reponse->getStatusCode() && '' !== trim((string) $reponse->getContent());
            $this->verifier($io, $ok, $nom, 'code HTTP ' . $reponse->getStatusCode());
        } catch (\Throwable $e) {
            $this->verifier($io, false, $nom, $e::class . ' : ' . mb_substr($e->getMessage(), 0, 300));
        }
    }
}
