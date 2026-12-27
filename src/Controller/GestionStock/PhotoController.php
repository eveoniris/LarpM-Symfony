<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockObjet;
use App\Service\StockPhotoService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Photo d'un objet : affichage (jamais depuis le dossier public), envoi ou remplacement, suppression.
 * Voir : toute personne qui consulte les objets. Changer : administrateur du stock ou responsable de la localisation.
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

    #[Route('', name: 'gestion_stock.objet.photo.envoyer', methods: ['POST'])]
    public function envoyer(Request $request, int $id): Response
    {
        $objet = $this->charger(StockObjet::class, $id);
        $this->denyAccessUnlessGranted('STOCK_MODIFIER', $objet);

        if (!$this->isCsrfTokenValid('gs_photo' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Photo non enregistrée : fichier trop lourd ou page ouverte depuis trop longtemps. Réessayez.');
        } else {
            $fichier = $request->files->get('photo');
            $this->executer(fn () => $this->photos->enregistrer($objet, $fichier instanceof UploadedFile ? $fichier : null), 'Photo enregistrée.');
        }

        return $this->redirectToRoute('gestion_stock.objet.fiche', ['id' => $id], 303);
    }

    #[Route('/supprimer', name: 'gestion_stock.objet.photo.supprimer', methods: ['POST'])]
    public function supprimer(Request $request, int $id): Response
    {
        $objet = $this->charger(StockObjet::class, $id);
        $this->denyAccessUnlessGranted('STOCK_MODIFIER', $objet);

        if (!$this->isCsrfTokenValid('gs_photo' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');
        } else {
            $this->executer(fn () => $this->photos->supprimer($objet), 'Photo supprimée.');
        }

        return $this->redirectToRoute('gestion_stock.objet.fiche', ['id' => $id], 303);
    }
}
