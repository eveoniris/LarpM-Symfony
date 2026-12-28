<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\StockLocalisation;
use App\Entity\StockRangement;
use App\Repository\StockRangementRepository;
use App\Security\Voter\StockVoter;
use App\Service\Api\DonneesJson;
use App\Service\StockRangementService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Localisations et rangements : consultation (STOCK_LOGISTIQUE), gestion des rangements (STOCK_MODIFIER).
 */
#[Route('/api/stock', name: 'api.stock.', format: 'json')]
#[IsGranted(StockVoter::LOGISTIQUE)]
#[OA\Tag(name: 'Stock : localisations et rangements')]
#[OA\Response(response: 401, description: 'Jeton absent ou invalide')]
#[OA\Response(response: 403, description: 'Droits insuffisants')]
final class ApiStockLieuController extends AbstractApiStockController
{
    #[OA\Get(summary: 'Localisations', description: 'STOCK_LOGISTIQUE. `modifiable` indique si l’utilisateur en est responsable.')]
    #[OA\Response(response: 200, description: 'Localisations, par code')]
    #[Route('/localisations', name: 'localisations', methods: ['GET'])]
    public function localisations(): JsonResponse
    {
        $localisations = $this->entityManager->getRepository(StockLocalisation::class)->findBy([], ['code' => 'ASC']);

        return $this->json(['items' => array_map($this->presentation->localisation(...), $localisations)]);
    }

    #[OA\Get(summary: 'Rangements d’une localisation', description: 'STOCK_LOGISTIQUE. « Hors rangement » (NA) d’abord, puis par code.')]
    #[OA\Response(response: 200, description: 'Rangements')]
    #[OA\Response(response: 404, description: 'Localisation introuvable')]
    #[Route('/localisations/{id}/rangements', name: 'rangements', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function rangements(int $id, StockRangementRepository $rangements): JsonResponse
    {
        return $this->repondre(function () use ($id, $rangements): JsonResponse {
            $localisation = $this->charger(StockLocalisation::class, $id, 'Localisation introuvable.');
            $nombres = $this->recherche->nombreObjetsParRangement($localisation);

            return $this->json([
                'items' => array_map(fn (StockRangement $r): array => $this->presentation->rangement($r, $nombres[(int) $r->getId()] ?? 0), $rangements->findByLocalisation($localisation)),
            ]);
        });
    }

    #[OA\Post(
        summary: 'Créer un rangement',
        description: 'STOCK_MODIFIER sur la localisation. `code` est obligatoire et unique dans la localisation.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(example: ['code' => 'V1', 'type' => 'Caisse', 'couleur' => 'Rouge', 'commentaire' => 'Bougies'])),
    )]
    #[OA\Response(response: 201, description: 'Rangement créé')]
    #[OA\Response(response: 404, description: 'Localisation introuvable')]
    #[OA\Response(response: 422, description: 'Donnée refusée')]
    #[Route('/localisations/{id}/rangements', name: 'rangement.creer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function creer(int $id, Request $request, StockRangementService $rangements): JsonResponse
    {
        return $this->repondre(function () use ($id, $request, $rangements): JsonResponse {
            $localisation = $this->charger(StockLocalisation::class, $id, 'Localisation introuvable.');
            $this->exigerModification($localisation);
            $json = DonneesJson::depuis($request, ['code', 'type', 'couleur', 'commentaire']);
            $rangement = $rangements->creer($localisation, $json->requis('code', $json->texte('code', 20)), $json->texte('type'), $json->texte('couleur'), $json->texte('commentaire'));

            return $this->json($this->presentation->rangement($rangement, 0), 201);
        });
    }

    #[OA\Patch(
        summary: 'Modifier un rangement',
        description: 'STOCK_MODIFIER. Seuls les champs envoyés changent ; `null` vide `type`, `couleur` ou `commentaire`. Déplacer un rangement vers une autre localisation se fait sur le site.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(example: ['type' => 'Cantine', 'commentaire' => null])),
    )]
    #[OA\Response(response: 200, description: 'Rangement à jour')]
    #[OA\Response(response: 404, description: 'Rangement introuvable')]
    #[OA\Response(response: 422, description: 'Donnée refusée')]
    #[Route('/rangements/{id}', name: 'rangement.modifier', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function modifier(int $id, Request $request, StockRangementService $rangements): JsonResponse
    {
        return $this->repondre(function () use ($id, $request, $rangements): JsonResponse {
            $rangement = $this->charger(StockRangement::class, $id, 'Rangement introuvable.');
            $this->exigerModification($rangement);
            $localisation = $rangement->getLocalisation() ?? throw new \LogicException('Ce rangement n’a pas de localisation.');
            $json = DonneesJson::depuis($request, ['code', 'type', 'couleur', 'commentaire', 'actif']);
            $rangements->modifier(
                $rangement,
                $json->contient('code') ? $json->requis('code', $json->texte('code', 20)) : (string) $rangement->getCode(),
                $json->contient('type') ? $json->texte('type') : $rangement->getType(),
                $json->contient('couleur') ? $json->texte('couleur') : $rangement->getCouleur(),
                $json->contient('commentaire') ? $json->texte('commentaire') : $rangement->getDescription(),
                $json->contient('actif') ? $json->requis('actif', $json->booleen('actif')) : true === $rangement->isActif(),
                $localisation,
                $this->utilisateur(),
            );

            return $this->json($this->presentation->rangement($rangement, $this->recherche->nombreObjetsParRangement($localisation)[$id] ?? 0));
        });
    }
}
