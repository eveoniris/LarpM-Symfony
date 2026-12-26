<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockPanier;
use App\Repository\StockPanierRepository;
use App\Service\StockPanierService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Onglet « Demandes » : l'historique des demandes d'emprunt de l'utilisateur connecté, avec leur statut
 * (En cours / Demandé / Accepté / Refusé / Annulé / Restitué). Le traitement par la logistique se fait
 * dans l'onglet « Dossiers d'emprunt ».
 */
#[IsGranted('STOCK_LOGISTIQUE')]
#[Route('/gestion-stock/demandes')]
class DemandeController extends GestionStockController
{
    public const STATUTS = [
        StockPanier::STATUT_EN_COURS,
        StockPanier::STATUT_DEMANDE,
        StockPanier::STATUT_ACCEPTE,
        StockPanier::STATUT_REFUSE,
        StockPanier::STATUT_ANNULE,
        StockPanierService::STATUT_RESTITUE,
    ];

    public function __construct(
        private readonly StockPanierService $panierService,
        private readonly StockPanierRepository $paniers,
    ) {
    }

    #[Route('', name: 'gestion_stock.demande.liste', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $statut = (string) $request->query->get('statut', 'tous');
        if ('tous' !== $statut && !in_array($statut, self::STATUTS, true)) {
            $statut = 'tous';
        }

        $utilisateur = $this->utilisateur();
        $lignes = [];
        $enCours = $this->paniers->trouverEnCours($utilisateur);
        $demandes = $this->paniers->demandesDe($utilisateur);
        if (null !== $enCours && $enCours->getLignes()->count() > 0) {
            array_unshift($demandes, $enCours);
        }
        foreach ($demandes as $d) {
            $affiche = $this->panierService->statutAffiche($d);
            if ('tous' === $statut || $affiche === $statut) {
                $lignes[] = ['demande' => $d, 'statut' => $affiche];
            }
        }

        return $this->afficher('demande/liste.twig', ['lignes' => $lignes, 'statut' => $statut, 'statuts' => self::STATUTS]);
    }
}
