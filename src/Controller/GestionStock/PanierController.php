<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\StockPanierObjet;
use App\Repository\StockPanierRepository;
use App\Service\StockPanierService;
use App\Service\StockPersonneService;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Panier d'emprunt de l'utilisateur connecté.
 * Emprunter : administrateur du stock, responsable d'une localisation ou scénariste (STOCK_EMPRUNTER).
 */
#[IsGranted('STOCK_EMPRUNTER')]
#[Route('/gestion-stock/panier')]
class PanierController extends GestionStockController
{
    public function __construct(
        private readonly StockPanierService $panierService,
        private readonly StockPanierRepository $paniers,
        private readonly StockPersonneService $personnes,
    ) {
    }

    #[Route('', name: 'gestion_stock.panier.voir', methods: ['GET'])]
    public function voir(): Response
    {
        $utilisateur = $this->utilisateur();
        $panier = $this->paniers->trouverEnCours($utilisateur);
        $disponibles = [];
        foreach ($panier?->getLignes() ?? [] as $ligne) {
            $objet = $ligne->getObjet();
            if (null !== $objet) {
                $disponibles[(int) $ligne->getId()] = $this->panierService->disponible($objet);
            }
        }

        return $this->afficher('panier/voir.twig', [
            'panier' => $panier,
            'disponibles' => $disponibles,
            'demandees' => null === $panier ? [] : $this->panierService->demandeesParAutres($panier),
            'demandes' => array_map(fn (StockPanier $d): array => ['demande' => $d, 'statut' => $this->panierService->statutAffiche($d)], $this->paniers->demandesDe($utilisateur)),
        ]);
    }

    #[Route('/ajouter/{id<\d+>}', name: 'gestion_stock.panier.ajouter', methods: ['POST'])]
    public function ajouter(Request $request, int $id): Response
    {
        $retour = $this->adresseRetour($request, $this->generateUrl('gestion_stock.panier.voir'));
        if (!$this->isCsrfTokenValid('gs_panier', (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');

            return $this->redirect($retour, 303);
        }

        $objet = $this->charger(StockObjet::class, $id);
        $quantite = (int) $request->request->get('quantite', 1);
        $numero = (string) $objet->getNumero();
        $this->executer(fn () => $this->panierService->ajouter($this->utilisateur(), $objet, $quantite), 'Objet « ' . $numero . ' » ajouté au panier.');

        return $this->redirect($retour, 303);
    }

    #[Route('/lignes/{id<\d+>}/modifier', name: 'gestion_stock.panier.ligne.modifier', methods: ['POST'])]
    public function modifierLigne(Request $request, int $id): Response
    {
        if (!$this->isCsrfTokenValid('gs_panier', (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');

            return $this->redirectToRoute('gestion_stock.panier.voir', [], 303);
        }

        $ligne = $this->charger(StockPanierObjet::class, $id);
        $quantite = (int) $request->request->get('quantite', 0);
        $this->executer(fn () => $this->panierService->modifierQuantite($this->utilisateur(), $ligne, $quantite), 'Quantité mise à jour.');

        return $this->redirectToRoute('gestion_stock.panier.voir', [], 303);
    }

    #[Route('/lignes/{id<\d+>}/retirer', name: 'gestion_stock.panier.ligne.retirer', methods: ['POST'])]
    public function retirerLigne(Request $request, int $id): Response
    {
        if (!$this->isCsrfTokenValid('gs_panier', (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');

            return $this->redirectToRoute('gestion_stock.panier.voir', [], 303);
        }

        $ligne = $this->charger(StockPanierObjet::class, $id);
        $this->executer(fn () => $this->panierService->retirer($this->utilisateur(), $ligne), 'Objet retiré du panier.');

        return $this->redirectToRoute('gestion_stock.panier.voir', [], 303);
    }

    #[Route('/vider', name: 'gestion_stock.panier.vider', methods: ['POST'])]
    public function vider(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('gs_panier', (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');
        } else {
            $this->executer(fn () => $this->panierService->vider($this->utilisateur()), 'Panier vidé.');
        }

        return $this->redirectToRoute('gestion_stock.panier.voir', [], 303);
    }

    #[Route('/valider', name: 'gestion_stock.panier.valider', methods: ['GET', 'POST'])]
    public function valider(Request $request): Response
    {
        $utilisateur = $this->utilisateur();
        $panier = $this->paniers->trouverEnCours($utilisateur);
        if (null === $panier || $panier->getLignes()->isEmpty()) {
            $this->addFlash('warning', 'Votre panier est vide : ajoutez d’abord des objets.');

            return $this->redirectToRoute('gestion_stock.panier.voir', [], 303);
        }

        $coordonnees = $this->personnes->coordonnees($utilisateur);
        $form = $this->formulaire($panier, $coordonnees);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            $lignes = [];
            foreach ($panier->getLignes() as $ligne) {
                $lignes[(int) $ligne->getId()] = [
                    'royaume' => $d['l' . $ligne->getId() . '_royaume'] ?? null,
                    'groupe' => $d['l' . $ligne->getId() . '_groupe'] ?? null,
                    'transverse' => $d['l' . $ligne->getId() . '_transverse'] ?? null,
                    'raison' => $d['l' . $ligne->getId() . '_raison'] ?? null,
                    'lieu' => $d['l' . $ligne->getId() . '_lieu'] ?? null,
                ];
            }
            $d['lignes'] = $lignes;

            $demande = null;
            $reussi = $this->executer(function () use ($utilisateur, $d, &$demande): void {
                $demande = $this->panierService->demander($utilisateur, $d);
            }, 'Votre demande d’emprunt a été envoyée à la logistique.');
            if ($reussi && null !== $demande) {
                return $this->redirectToRoute('gestion_stock.panier.demande', ['id' => $demande->getId()], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('panier/valider.twig', ['panier' => $panier, 'form' => $form->createView(), 'coordonnees' => $coordonnees]);
    }

    #[Route('/demandes/{id<\d+>}', name: 'gestion_stock.panier.demande', methods: ['GET'])]
    public function demande(int $id): Response
    {
        $panier = $this->charger(StockPanier::class, $id);
        if ($panier->getUtilisateur()?->getId() !== $this->utilisateur()->getId() || StockPanier::STATUT_EN_COURS === $panier->getStatut()) {
            throw $this->createNotFoundException('Demande introuvable.');
        }

        return $this->afficher('panier/demande.twig', ['panier' => $panier, 'logistique' => false, 'statut_aff' => $this->panierService->statutAffiche($panier)]);
    }

    #[Route('/demandes/{id<\d+>}/annuler', name: 'gestion_stock.panier.demande.annuler', methods: ['POST'])]
    public function annuler(Request $request, int $id): Response
    {
        $panier = $this->charger(StockPanier::class, $id);
        if (!$this->isCsrfTokenValid('gs_panier', (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');
        } else {
            $this->executer(fn () => $this->panierService->annuler($this->utilisateur(), $panier), 'Demande annulée.');
        }

        return $this->redirectToRoute('gestion_stock.panier.demande', ['id' => $id], 303);
    }

    /**
     * @param array{nom: string, telephone: string|null, email: string|null} $coordonnees celles du compte connecté, proposées par défaut
     */
    private function formulaire(StockPanier $panier, array $coordonnees): FormInterface
    {
        $donnees = [
            'nomEmprunteur' => $panier->getNomEmprunteur() ?? $coordonnees['nom'],
            'email' => $panier->getEmail() ?? $coordonnees['email'],
            'telephone' => $panier->getTelephone() ?? $coordonnees['telephone'],
            'adresse' => $panier->getAdresse(),
            'pieceIdentite' => $panier->getPieceIdentite(),
            'dateRetourPrevue' => $panier->getDateRetourPrevue(),
            'memesRaisonEtLieu' => $panier->isMemesRaisonEtLieu(),
            'raisonEmprunt' => $panier->getRaisonEmprunt(),
            'lieuUtilisation' => $panier->getLieuUtilisation(),
            'commentaire' => $panier->getCommentaire(),
        ];
        foreach ($panier->getLignes() as $ligne) {
            $donnees['l' . $ligne->getId() . '_raison'] = $ligne->getRaisonEmprunt();
            $donnees['l' . $ligne->getId() . '_lieu'] = $ligne->getLieuUtilisation();
        }

        // Trois menus déroulants facultatifs : Royaume (territoires), Groupe, Groupe transversal.
        $listes = $this->panierService->instancesDuRoyaume();
        $menus = [
            'royaume' => 'Royaume (Facultatif)',
            'groupe' => 'Groupe (Facultatif)',
            'transverse' => 'Groupe transversal (Facultatif)',
        ];
        $champ = static fn (string $cle, array $listes, array $menus): array => [
            'label' => $menus[$cle],
            'required' => false,
            'choices' => array_combine($listes[$cle], $listes[$cle]),
            'placeholder' => '— Aucun —',
        ];

        $b = $this
            ->createFormBuilder($donnees)
            ->add('nomEmprunteur', TextType::class, ['label' => 'Prénom et nom de l’emprunteur', 'attr' => StockPersonneService::CHAMP, 'help' => StockPersonneService::AIDE])
            ->add('telephone', TextType::class, ['label' => 'Téléphone', 'required' => true])
            ->add('email', TextType::class, ['label' => 'Adresse e-mail (pour les relances)', 'required' => false])
            ->add('adresse', TextareaType::class, ['label' => 'Adresse postale', 'required' => false, 'attr' => ['rows' => 2]])
            ->add('pieceIdentite', TextType::class, ['label' => 'Pièce d’identité (type et numéro)', 'required' => false])
            ->add('dateRetourPrevue', DateType::class, ['label' => 'Date de retour prévue', 'widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => true])
            ->add('memesRaisonEtLieu', CheckboxType::class, ['label' => 'Tous les objets ont la même raison d’emprunt et le même lieu d’utilisation', 'required' => false])
            ->add('royaume', ChoiceType::class, $champ('royaume', $listes, $menus))
            ->add('groupe', ChoiceType::class, $champ('groupe', $listes, $menus))
            ->add('transverse', ChoiceType::class, $champ('transverse', $listes, $menus))
            ->add('raisonEmprunt', TextareaType::class, [
                'label' => 'Raison de l’emprunt',
                'required' => false,
                'attr' => ['rows' => 3],
                'help' => 'Motif : S’il y a lieu, nom de l’instance. Indiquez l’usage en jeu, prêt pour un événement extérieur, réparation externe, prêt à un autre GN, etc.',
            ])
            ->add('lieuUtilisation', TextareaType::class, [
                'label' => 'Lieu d’utilisation',
                'required' => false,
                'attr' => ['rows' => 3],
                'help' => 'Essentiel à la logistique pour préparer la livraison, en particulier pour la mise en place d’un LH avec de nombreuses demandes.',
            ]);

        foreach ($panier->getLignes() as $ligne) {
            foreach (array_keys($menus) as $cle) {
                $b->add('l' . $ligne->getId() . '_' . $cle, ChoiceType::class, $champ($cle, $listes, $menus));
            }
            $b->add('l' . $ligne->getId() . '_raison', TextareaType::class, ['label' => 'Raison de l’emprunt', 'required' => false, 'attr' => ['rows' => 2]]);
            $b->add('l' . $ligne->getId() . '_lieu', TextareaType::class, ['label' => 'Lieu d’utilisation', 'required' => false, 'attr' => ['rows' => 2]]);
        }

        return $b
            ->add('commentaire', TextareaType::class, [
                'label' => 'Commentaire (facultatif)',
                'required' => false,
                'attr' => ['rows' => 2],
                'help' => 'Donnez des détails sur le but du projet ou des effets désirés (Ex : éclairage vert pour une ambiance de zombie).',
            ])
            ->add('envoyer', SubmitType::class, ['label' => 'Envoyer la demande à la logistique'])
            ->getForm();
    }

    /**
     * Adresse de retour fournie par le formulaire : uniquement un chemin interne du site (jamais un autre site).
     */
    private function adresseRetour(Request $request, string $defaut): string
    {
        $retour = (string) $request->request->get('retour', '');

        return str_starts_with($retour, '/') && !str_starts_with($retour, '//') && !str_contains($retour, '\\') ? $retour : $defaut;
    }
}
