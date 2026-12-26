<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Service\StockRechercheService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('STOCK_LOGISTIQUE')]
#[Route('/gestion-stock/mouvements')]
class MouvementController extends GestionStockController
{
    public function __construct(
        private readonly StockRechercheService $recherche,
    ) {
    }

    #[Route('', name: 'gestion_stock.mouvement.liste', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $texte = trim((string) $request->query->get('q', ''));
        $query = $request->query->all();
        unset($query['page']);

        return $this->afficher('mouvement/liste.twig', [
            'resultat' => $this->recherche->rechercherMouvements($texte, $this->numeroPage($request)),
            'texte' => $texte,
            'query' => $query,
            'route' => 'gestion_stock.mouvement.liste',
            'routeParams' => [],
        ]);
    }
}
