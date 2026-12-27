<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockObjet;
use App\Service\StockFactureService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Facture d'achat d'un objet. Voir et télécharger : logistique seulement (elle contient des prix et des coordonnées).
 * Elle se change dans le formulaire « Modifier » (ObjetController).
 */
#[IsGranted('STOCK_LOGISTIQUE')]
#[Route('/gestion-stock/objets/{id<\d+>}/facture')]
class FactureController extends GestionStockController
{
    public function __construct(
        private readonly StockFactureService $factures,
    ) {
    }

    #[Route('', name: 'gestion_stock.objet.facture', methods: ['GET'])]
    public function voir(Request $request, int $id): Response
    {
        $objet = $this->charger(StockObjet::class, $id);
        $chemin = $this->factures->chemin($objet);
        if (null === $chemin) {
            throw $this->createNotFoundException('Cet objet n’a pas de facture.');
        }

        $extension = pathinfo($chemin, PATHINFO_EXTENSION);
        $reponse = new BinaryFileResponse($chemin, public: false);
        $reponse->headers->set('Content-Type', (string) array_search($extension, StockFactureService::TYPES, true));
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');
        $reponse->setContentDisposition(
            $request->query->getBoolean('telecharger') ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
            'facture-' . trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $objet->getNumero()), '-') . '.' . $extension,
        );

        return $reponse;
    }
}
