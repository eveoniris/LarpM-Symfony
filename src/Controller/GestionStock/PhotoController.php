<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockObjet;
use App\Service\StockPhotoService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Photo d'un objet : affichage (jamais depuis le dossier public), pour toute personne qui consulte les objets.
 * Elle se change dans le formulaire « Modifier » (ObjetController).
 */
#[IsGranted('STOCK_LIRE')]
#[Route('/gestion-stock/objets/{id<\d+>}/photo')]
class PhotoController extends GestionStockController
{
    public function __construct(
        private readonly StockPhotoService $photos,
    ) {
    }

    #[Route('', name: 'gestion_stock.objet.photo', methods: ['GET'])]
    public function voir(int $id): Response
    {
        $chemin = $this->photos->chemin($this->charger(StockObjet::class, $id));
        if (null === $chemin) {
            throw $this->createNotFoundException('Cet objet n’a pas de photo.');
        }

        $reponse = new BinaryFileResponse($chemin, public: false);
        $reponse->headers->set('Content-Type', (string) array_search(pathinfo($chemin, PATHINFO_EXTENSION), StockPhotoService::TYPES, true));
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');

        return $reponse;
    }
}
