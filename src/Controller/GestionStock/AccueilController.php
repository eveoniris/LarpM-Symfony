<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Service\StockRechercheService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('STOCK_LIRE')]
#[Route('/gestion-stock')]
class AccueilController extends GestionStockController
{
    public function __construct(
        private readonly StockRechercheService $recherche,
    ) {
    }

    #[Route('', name: 'gestion_stock.accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        return $this->afficher('accueil.twig', [
            'stats' => $this->recherche->statistiques(),
            'objets' => $this->recherche->derniersObjets(),
            'dossiers' => $this->recherche->dossiersASurveiller(),
            'mouvements' => $this->recherche->derniersMouvements(),
        ]);
    }
}
