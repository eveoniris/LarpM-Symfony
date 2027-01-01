<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockEmprunt;
use App\Entity\StockPanier;
use App\Service\StockPanierService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Fiche d'un dossier demandé (onglet « Dossiers d'emprunt », logistique) : liste complète des objets,
 * boutons Accepter (caution obligatoire) / Refuser (motif obligatoire). Accepter crée le dossier d'emprunt.
 * La suppression est réservée à l'administrateur du stock.
 */
#[IsGranted('STOCK_LOGISTIQUE')]
#[Route('/gestion-stock/dossiers/demandes')]
class DossierDemandeController extends GestionStockController
{
    public function __construct(
        private readonly StockPanierService $panierService,
    ) {
    }

    #[Route('/{id<\d+>}', name: 'gestion_stock.emprunt.demande.fiche', methods: ['GET'])]
    public function fiche(int $id): Response
    {
        $panier = $this->charger(StockPanier::class, $id);
        if (StockPanier::STATUT_EN_COURS === $panier->getStatut()) {
            throw $this->createNotFoundException('Demande introuvable.');
        }

        $disponibles = [];
        foreach ($panier->getLignes() as $ligne) {
            $objet = $ligne->getObjet();
            if (null !== $objet) {
                $disponibles[(int) $ligne->getId()] = $this->panierService->disponible($objet);
            }
        }

        return $this->afficher('panier/demande.twig', [
            'panier' => $panier,
            'logistique' => true,
            'modes' => StockEmprunt::MODES_PAIEMENT,
            'disponibles' => $disponibles,
            'demandees' => $this->panierService->demandeesParAutres($panier),
        ]);
    }

    #[Route('/{id<\d+>}/accepter', name: 'gestion_stock.emprunt.demande.accepter', methods: ['POST'])]
    public function accepter(Request $request, int $id): Response
    {
        $panier = $this->charger(StockPanier::class, $id);
        if (!$this->isCsrfTokenValid('gs_demande' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');

            return $this->redirectToRoute('gestion_stock.emprunt.demande.fiche', ['id' => $id], 303);
        }

        $emprunt = null;
        $caution = (string) $request->request->get('caution');
        $mode = (string) $request->request->get('mode');
        $reussi = $this->executer(function () use ($panier, $caution, $mode, &$emprunt): void {
            $emprunt = $this->panierService->accepter($panier, $this->utilisateur(), $caution, $mode);
        }, 'Demande acceptée : le dossier d’emprunt a été créé.');
        if ($reussi && null !== $emprunt) {
            return $this->redirectToRoute('gestion_stock.emprunt.fiche', ['id' => $emprunt->getId()], 303);
        }

        return $this->redirectToRoute('gestion_stock.emprunt.demande.fiche', ['id' => $id], 303);
    }

    #[Route('/{id<\d+>}/refuser', name: 'gestion_stock.emprunt.demande.refuser', methods: ['POST'])]
    public function refuser(Request $request, int $id): Response
    {
        $panier = $this->charger(StockPanier::class, $id);
        if (!$this->isCsrfTokenValid('gs_demande' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');
        } else {
            $this->executer(fn () => $this->panierService->refuser($panier, $this->utilisateur(), (string) $request->request->get('motif', '')), 'Demande refusée.');
        }

        return $this->redirectToRoute('gestion_stock.emprunt.demande.fiche', ['id' => $id], 303);
    }

    #[IsGranted('STOCK_ADMIN')]
    #[Route('/{id<\d+>}/supprimer', name: 'gestion_stock.emprunt.demande.supprimer', methods: ['POST'])]
    public function supprimer(Request $request, int $id): Response
    {
        $panier = $this->charger(StockPanier::class, $id);
        $numero = $panier->getNumeroDemande();

        if (!$this->isCsrfTokenValid('gs_suppr_demande' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');
        } elseif ($this->executer(fn () => $this->panierService->supprimer($panier), 'Demande ' . $numero . ' supprimée.')) {
            return $this->redirectToRoute('gestion_stock.emprunt.liste', [], 303);
        }

        return $this->redirectToRoute('gestion_stock.emprunt.demande.fiche', ['id' => $id], 303);
    }
}
