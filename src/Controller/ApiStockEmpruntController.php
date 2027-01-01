<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\StockEmprunt;
use App\Entity\StockEmpruntObjet;
use App\Entity\StockPanier;
use App\Exception\ApiStockException;
use App\Security\Voter\StockVoter;
use App\Service\Api\DonneesJson;
use App\Service\StockPanierService;
use App\Service\StockRetourService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Demandes et dossiers d'emprunt : tout est réservé à la logistique (STOCK_LOGISTIQUE), pour tout le stock.
 */
#[Route('/api/stock', name: 'api.stock.', format: 'json')]
#[IsGranted(StockVoter::LOGISTIQUE)]
#[OA\Tag(name: 'Stock : emprunts')]
#[OA\Response(response: 401, description: 'Jeton absent ou invalide')]
#[OA\Response(response: 403, description: 'Droits insuffisants')]
final class ApiStockEmpruntController extends AbstractApiStockController
{
    #[OA\Get(
        summary: 'Demandes et dossiers d’emprunt',
        description: 'STOCK_LOGISTIQUE. Les demandes à traiter d’abord, 25 par page. `type` vaut `demande` ou `dossier` et indique quelle fiche appeler.',
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', description: 'Numéro ou nom de l’emprunteur', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'statut', in: 'query', schema: new OA\Schema(type: 'string', enum: ['Demandé', 'Refusé', 'Annulé', 'En cours', 'En retard', 'Litige', 'Clôturé'])),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', default: 1, minimum: 1)),
        ],
    )]
    #[OA\Response(response: 200, description: 'Page de demandes et dossiers')]
    #[Route('/emprunts', name: 'emprunts', methods: ['GET'])]
    public function liste(Request $request): JsonResponse
    {
        return $this->repondre(function () use ($request): JsonResponse {
            $resultat = $this->recherche->rechercherDossiers($request->query->getString('statut'), $request->query->getString('q'), $this->page($request));
            $items = array_map(static fn (array $l): array => [
                'type' => $l['type'],
                'id' => $l['id'],
                'numero' => $l['numero'],
                'statut' => $l['statut'],
                'emprunteur' => $l['emprunteur'],
                'localisations' => $l['localisations'],
                'lieu' => $l['lieu'],
                'date_retour_prevue' => $l['retour'] instanceof \DateTimeInterface ? $l['retour']->format('Y-m-d') : null,
            ], $resultat['lignes']);

            return $this->pagine($resultat, $items);
        });
    }

    #[OA\Get(summary: 'Dossier d’emprunt', description: 'STOCK_LOGISTIQUE. L’adresse, la pièce d’identité et la caution ne sont pas renvoyées.')]
    #[OA\Response(response: 200, description: 'Dossier et ses objets')]
    #[OA\Response(response: 404, description: 'Dossier introuvable')]
    #[Route('/dossiers/{id}', name: 'dossier', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function dossier(int $id): JsonResponse
    {
        return $this->repondre(fn (): JsonResponse => $this->json($this->presentation->dossier($this->charger(StockEmprunt::class, $id, 'Dossier introuvable.'))));
    }

    #[OA\Post(
        summary: 'Enregistrer un retour',
        description: 'STOCK_LOGISTIQUE. `ligne` est l’id d’une ligne du dossier. Un retour peut être partiel. Vendu, Détruit et Perdu diminuent le stock. L’état de la fiche de l’objet ne change que si tout son stock revient dans un même état. Facultatif : `commentaire` (d’une ligne) s’ajoute à la fiche avec la date du retour, `responsable` est le nom de la personne qui reçoit les objets (par défaut, vous), `montant_retenu` est le total retenu sur la caution.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(example: [
            'lignes' => [['ligne' => 41, 'quantite' => 2, 'etat' => 'Bon état'], ['ligne' => 41, 'quantite' => 1, 'etat' => 'Perdu', 'commentaire' => 'Non retrouvé']],
            'responsable' => 'Prénom Nom',
            'montant_retenu' => 10,
            'commentaire' => 'Retour du GN',
        ])),
    )]
    #[OA\Response(response: 201, description: 'Dossier à jour')]
    #[OA\Response(response: 404, description: 'Dossier introuvable')]
    #[OA\Response(response: 422, description: 'Retour refusé (quantité trop grande, dossier clôturé…)')]
    #[Route('/dossiers/{id}/retours', name: 'dossier.retour', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function retour(int $id, Request $request, StockRetourService $retours): JsonResponse
    {
        return $this->repondre(function () use ($id, $request, $retours): JsonResponse {
            $dossier = $this->charger(StockEmprunt::class, $id, 'Dossier introuvable.');
            $json = DonneesJson::depuis($request, ['lignes', 'commentaire', 'responsable', 'montant_retenu']);
            $lignes = [];
            foreach ($json->objets('lignes', ['ligne', 'quantite', 'etat', 'commentaire']) as $saisie) {
                $lignes[] = [
                    'empruntObjet' => $this->charger(StockEmpruntObjet::class, $saisie->requis('ligne', $saisie->entier('ligne')), 'Une ligne ne fait pas partie de ce dossier.', 422),
                    'quantite' => $saisie->requis('quantite', $saisie->entier('quantite')),
                    'etatReception' => $saisie->requis('etat', $saisie->texte('etat')),
                    'commentaire' => $saisie->texte('commentaire'),
                ];
            }
            $retenue = $json->decimal('montant_retenu', 99_999_999, 2);
            $retours->enregistrerRetour($dossier, $this->utilisateur(), $lignes, $json->texte('commentaire'), $json->texte('responsable'), null === $retenue ? [] : ['montantRetenu' => $retenue]);

            return $this->json($this->presentation->dossier($dossier), 201);
        });
    }

    #[OA\Get(summary: 'Demande d’emprunt', description: 'STOCK_LOGISTIQUE. Avec la quantité disponible de chaque objet.')]
    #[OA\Response(response: 200, description: 'Demande et ses objets')]
    #[OA\Response(response: 404, description: 'Demande introuvable')]
    #[Route('/demandes/{id}', name: 'demande', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function demande(int $id): JsonResponse
    {
        return $this->repondre(fn (): JsonResponse => $this->json($this->presentation->demande($this->chargerDemande($id))));
    }

    #[OA\Post(
        summary: 'Accepter une demande',
        description: 'STOCK_LOGISTIQUE. Crée le dossier d’emprunt. `presence_responsable` doit valoir true : comme sur le site, la personne s’engage à ce qu’un responsable de sortie soit présent le jour du retrait. `caution` est obligatoire (0 s’il n’y en a pas) ; `mode_paiement` (Espèces, Chèque ou Virement) l’est dès qu’il y a une caution.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(example: ['presence_responsable' => true, 'caution' => 50, 'mode_paiement' => 'Chèque'])),
    )]
    #[OA\Response(response: 201, description: 'Dossier créé')]
    #[OA\Response(response: 404, description: 'Demande introuvable')]
    #[OA\Response(response: 422, description: 'Demande déjà traitée, stock insuffisant, engagement ou caution absents')]
    #[Route('/demandes/{id}/accepter', name: 'demande.accepter', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function accepter(int $id, Request $request, StockPanierService $paniers): JsonResponse
    {
        return $this->repondre(function () use ($id, $request, $paniers): JsonResponse {
            $demande = $this->chargerDemande($id);
            $json = DonneesJson::depuis($request, ['presence_responsable', 'caution', 'mode_paiement']);
            if (true !== $json->booleen('presence_responsable')) {
                throw new ApiStockException('presence_responsable : confirmez qu’un responsable de sortie sera présent le jour du retrait.');
            }

            $dossier = $paniers->accepter($demande, $this->utilisateur(), $json->decimal('caution', 99_999_999, 2), $json->texte('mode_paiement'));

            return $this->json($this->presentation->dossier($dossier), 201);
        });
    }

    #[OA\Post(
        summary: 'Refuser une demande',
        description: 'STOCK_LOGISTIQUE. Le motif est obligatoire : l’emprunteur le voit.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(example: ['motif' => 'Objet déjà réservé'])),
    )]
    #[OA\Response(response: 200, description: 'Demande refusée')]
    #[OA\Response(response: 404, description: 'Demande introuvable')]
    #[OA\Response(response: 422, description: 'Demande déjà traitée ou motif absent')]
    #[Route('/demandes/{id}/refuser', name: 'demande.refuser', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function refuser(int $id, Request $request, StockPanierService $paniers): JsonResponse
    {
        return $this->repondre(function () use ($id, $request, $paniers): JsonResponse {
            $demande = $this->chargerDemande($id);
            $paniers->refuser($demande, $this->utilisateur(), (string) DonneesJson::depuis($request, ['motif'])->texte('motif'));

            return $this->json($this->presentation->demande($demande));
        });
    }

    /**
     * Un panier pas encore envoyé n'est visible que de son propriétaire.
     */
    private function chargerDemande(int $id): StockPanier
    {
        $demande = $this->charger(StockPanier::class, $id, 'Demande introuvable.');
        if (StockPanier::STATUT_EN_COURS === $demande->getStatut()) {
            throw new ApiStockException('Demande introuvable.', 404);
        }

        return $demande;
    }
}
