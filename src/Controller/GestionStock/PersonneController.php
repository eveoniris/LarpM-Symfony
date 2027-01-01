<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Service\StockPersonneService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Noms proposés pendant la saisie d'un emprunteur ou d'un responsable. Aucune coordonnée n'est renvoyée.
 */
#[IsGranted('STOCK_EMPRUNTER')]
class PersonneController extends GestionStockController
{
    #[Route('/gestion-stock/personnes', name: 'gestion_stock.personnes', methods: ['GET'])]
    public function rechercher(Request $request, StockPersonneService $personnes): JsonResponse
    {
        return $this->json($personnes->rechercher($request->query->getString('q')), headers: ['Cache-Control' => 'no-store, private']);
    }
}
