<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\StockPanierObjet;
use App\Exception\ApiStockException;
use App\Repository\StockPanierRepository;
use App\Security\Voter\StockVoter;
use App\Service\Api\DonneesJson;
use App\Service\Api\StockApiPresentation;
use App\Service\StockPanierService;
use App\Service\StockPersonneService;
use App\Service\StockRechercheService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Panier d'emprunt et demandes de l'utilisateur connecté (STOCK_EMPRUNTER) : chacun ne voit et ne change que les siens.
 */
#[Route('/api/stock/panier', name: 'api.stock.panier.', format: 'json')]
#[IsGranted(StockVoter::EMPRUNTER)]
#[OA\Tag(name: 'Stock : panier d’emprunt')]
#[OA\Response(response: 401, description: 'Jeton absent ou invalide')]
#[OA\Response(response: 403, description: 'Droits insuffisants')]
final class ApiStockPanierController extends AbstractApiStockController
{
    /** Champ JSON => clé attendue par StockPanierService. */
    private const array INSTANCES = ['royaume' => 'royaume', 'groupe' => 'groupe', 'groupe_transversal' => 'transverse'];

    public function __construct(
        EntityManagerInterface $entityManager,
        StockRechercheService $recherche,
        StockApiPresentation $presentation,
        private readonly StockPanierService $service,
        private readonly StockPanierRepository $paniers,
        private readonly StockPersonneService $personnes,
    ) {
        parent::__construct($entityManager, $recherche, $presentation);
    }

    #[OA\Get(summary: 'Mon panier', description: 'STOCK_EMPRUNTER. `disponible` est la quantité encore empruntable de chaque objet.')]
    #[OA\Response(response: 200, description: 'Lignes du panier', content: new OA\JsonContent(example: [
        'lignes' => [['id' => 7, 'objet' => ['id' => 12, 'numero' => 'LOG-ORAN2-OB001', 'nom' => 'Lanterne'], 'quantite' => 2, 'disponible' => 5]],
    ]))]
    #[Route('', name: 'voir', methods: ['GET'])]
    public function voir(): JsonResponse
    {
        return $this->panier();
    }

    #[OA\Post(
        summary: 'Ajouter un objet au panier',
        description: 'STOCK_EMPRUNTER. Si l’objet est déjà dans le panier, la quantité s’ajoute.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(example: ['objet' => 12, 'quantite' => 2])),
    )]
    #[OA\Response(response: 201, description: 'Panier à jour')]
    #[OA\Response(response: 422, description: 'Objet inconnu, non empruntable ou quantité indisponible')]
    #[Route('/lignes', name: 'ajouter', methods: ['POST'])]
    public function ajouter(Request $request): JsonResponse
    {
        return $this->repondre(function () use ($request): JsonResponse {
            $json = DonneesJson::depuis($request, ['objet', 'quantite']);
            $objet = $this->charger(StockObjet::class, $json->requis('objet', $json->entier('objet')), 'objet : identifiant inconnu.', 422);
            $this->service->ajouter($this->utilisateur(), $objet, $json->contient('quantite') ? $json->requis('quantite', $json->entier('quantite')) : 1);

            return $this->panier(201);
        });
    }

    #[OA\Patch(summary: 'Changer la quantité d’une ligne', description: 'STOCK_EMPRUNTER.', requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(example: ['quantite' => 3])))]
    #[OA\Response(response: 200, description: 'Panier à jour')]
    #[OA\Response(response: 404, description: 'Ligne absente de votre panier')]
    #[OA\Response(response: 422, description: 'Quantité refusée')]
    #[Route('/lignes/{id}', name: 'modifier', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function modifier(int $id, Request $request): JsonResponse
    {
        return $this->repondre(function () use ($id, $request): JsonResponse {
            $ligne = $this->ligne($id);
            $json = DonneesJson::depuis($request, ['quantite']);
            $this->service->modifierQuantite($this->utilisateur(), $ligne, $json->requis('quantite', $json->entier('quantite')));

            return $this->panier();
        });
    }

    #[OA\Delete(summary: 'Retirer une ligne', description: 'STOCK_EMPRUNTER.')]
    #[OA\Response(response: 200, description: 'Panier à jour')]
    #[OA\Response(response: 404, description: 'Ligne absente de votre panier')]
    #[Route('/lignes/{id}', name: 'retirer', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function retirer(int $id): JsonResponse
    {
        return $this->repondre(function () use ($id): JsonResponse {
            $this->service->retirer($this->utilisateur(), $this->ligne($id));

            return $this->panier();
        });
    }

    #[OA\Delete(summary: 'Vider le panier', description: 'STOCK_EMPRUNTER.')]
    #[OA\Response(response: 200, description: 'Panier vide')]
    #[Route('', name: 'vider', methods: ['DELETE'])]
    public function vider(): JsonResponse
    {
        return $this->repondre(function (): JsonResponse {
            $this->service->vider($this->utilisateur());

            return $this->panier();
        });
    }

    #[OA\Get(summary: 'Choix pour la raison de l’emprunt', description: 'STOCK_EMPRUNTER. Royaumes, groupes et groupes transversaux à proposer (facultatifs) à l’envoi du panier.')]
    #[OA\Response(response: 200, description: 'Listes de noms')]
    #[Route('/instances', name: 'instances', methods: ['GET'])]
    public function instances(): JsonResponse
    {
        $listes = $this->service->instancesDuRoyaume();

        return $this->json(array_map(static fn (string $cle): array => $listes[$cle], self::INSTANCES));
    }

    #[OA\Post(
        summary: 'Envoyer le panier à la logistique',
        description: 'STOCK_EMPRUNTER. Obligatoires : `date_retour_prevue`, `telephone` (s’il manque dans le compte), et `raison` + `lieu`. Si les objets n’ont pas tous la même raison et le même lieu, mettre `meme_raison_et_lieu` à false et les donner dans `lignes` pour chaque ligne du panier. Sans `nom`, l’emprunteur est l’utilisateur connecté : le nom, le téléphone et l’e-mail de son compte sont repris.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(example: [
            'telephone' => '0600000000',
            'date_retour_prevue' => '2027-05-10',
            'meme_raison_et_lieu' => true,
            'royaume' => 'Aquilonie',
            'raison' => 'Décor de la taverne',
            'lieu' => 'Taverne',
        ])),
    )]
    #[OA\Response(response: 201, description: 'Demande envoyée')]
    #[OA\Response(response: 422, description: 'Panier vide, donnée manquante ou quantité devenue indisponible')]
    #[Route('/envoyer', name: 'envoyer', methods: ['POST'])]
    public function envoyer(Request $request): JsonResponse
    {
        return $this->repondre(function () use ($request): JsonResponse {
            $utilisateur = $this->utilisateur();
            $json = DonneesJson::depuis($request, [
                'nom',
                'telephone',
                'email',
                'adresse',
                'piece_identite',
                'date_retour_prevue',
                'meme_raison_et_lieu',
                'raison',
                'lieu',
                'commentaire',
                'lignes',
                ...array_keys(self::INSTANCES),
            ]);
            $listes = $this->service->instancesDuRoyaume();
            $lignes = [];
            foreach ($json->objets('lignes', ['ligne', 'raison', 'lieu', ...array_keys(self::INSTANCES)]) as $saisie) {
                $id = $saisie->requis('ligne', $saisie->entier('ligne'));
                $this->ligne($id, 422);
                $lignes[$id] = $this->raisonEtLieu($saisie, $listes, 'raison', 'lieu');
            }

            // Les coordonnées du compte ne servent que s'il emprunte pour lui-même.
            $compte = $this->personnes->coordonnees($utilisateur);
            $pourSoi = null === $json->texte('nom');
            $demande = $this->service->demander($utilisateur, [
                'nomEmprunteur' => $json->texte('nom') ?? $compte['nom'],
                'telephone' => $json->texte('telephone') ?? ($pourSoi ? $compte['telephone'] : null),
                'email' => $json->texte('email') ?? ($pourSoi ? $compte['email'] : null),
                'adresse' => $json->texte('adresse'),
                'pieceIdentite' => $json->texte('piece_identite'),
                'dateRetourPrevue' => $json->requis('date_retour_prevue', $json->date('date_retour_prevue')),
                'memesRaisonEtLieu' => $json->booleen('meme_raison_et_lieu') ?? true,
                'commentaire' => $json->texte('commentaire'),
                'lignes' => $lignes,
            ] + $this->raisonEtLieu($json, $listes, 'raisonEmprunt', 'lieuUtilisation'));

            return $this->json($this->demandeSuivie($demande), 201);
        });
    }

    #[OA\Get(summary: 'Mes demandes', description: 'STOCK_EMPRUNTER. Les plus récentes d’abord. `statut` : Demandé, Accepté, Refusé (voir `motif_refus`), Annulé ou Restitué.')]
    #[OA\Response(response: 200, description: 'Demandes envoyées')]
    #[Route('/demandes', name: 'demandes', methods: ['GET'])]
    public function demandes(): JsonResponse
    {
        return $this->json(['items' => array_map($this->demandeSuivie(...), $this->paniers->demandesDe($this->utilisateur()))]);
    }

    #[OA\Get(summary: 'Une de mes demandes', description: 'STOCK_EMPRUNTER.')]
    #[OA\Response(response: 200, description: 'Demande')]
    #[OA\Response(response: 404, description: 'Demande introuvable parmi les vôtres')]
    #[Route('/demandes/{id}', name: 'demande', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function demande(int $id): JsonResponse
    {
        return $this->repondre(fn (): JsonResponse => $this->json($this->demandeSuivie($this->maDemande($id))));
    }

    #[OA\Post(summary: 'Annuler une demande', description: 'STOCK_EMPRUNTER. Possible tant que la logistique ne l’a pas traitée.')]
    #[OA\Response(response: 200, description: 'Demande annulée')]
    #[OA\Response(response: 404, description: 'Demande introuvable parmi les vôtres')]
    #[OA\Response(response: 422, description: 'Demande déjà traitée')]
    #[Route('/demandes/{id}/annuler', name: 'demande.annuler', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function annuler(int $id): JsonResponse
    {
        return $this->repondre(function () use ($id): JsonResponse {
            $demande = $this->maDemande($id);
            $this->service->annuler($this->utilisateur(), $demande);

            return $this->json($this->demandeSuivie($demande));
        });
    }

    private function panier(int $statut = 200): JsonResponse
    {
        $lignes = $this->paniers->trouverEnCours($this->utilisateur())?->getLignes()->toArray() ?? [];

        return $this->json(['lignes' => array_values(array_map($this->presentation->lignePanier(...), $lignes))], $statut);
    }

    /**
     * Une ligne du panier d'un autre, ou d'une demande déjà envoyée, est « introuvable ».
     */
    private function ligne(int $id, int $statut = 404): StockPanierObjet
    {
        $message = 'Cette ligne n’est pas dans votre panier.';
        $ligne = $this->charger(StockPanierObjet::class, $id, $message, $statut);
        $panier = $ligne->getPanier();
        if (null === $panier || $panier->getUtilisateur()?->getId() !== $this->utilisateur()->getId() || StockPanier::STATUT_EN_COURS !== $panier->getStatut()) {
            throw new ApiStockException($message, $statut);
        }

        return $ligne;
    }

    private function maDemande(int $id): StockPanier
    {
        $demande = $this->charger(StockPanier::class, $id, 'Demande introuvable.');
        if ($demande->getUtilisateur()?->getId() !== $this->utilisateur()->getId() || StockPanier::STATUT_EN_COURS === $demande->getStatut()) {
            throw new ApiStockException('Demande introuvable.', 404);
        }

        return $demande;
    }

    /**
     * Demande vue par l'emprunteur : son statut tient compte du retour des objets (« Restitué »).
     *
     * @return array<string, mixed>
     */
    private function demandeSuivie(StockPanier $demande): array
    {
        return ['statut' => $this->service->statutAffiche($demande)] + $this->presentation->demande($demande);
    }

    /**
     * @param array{royaume: list<string>, groupe: list<string>, transverse: list<string>} $listes
     *
     * @return array<string, string|null>
     */
    private function raisonEtLieu(DonneesJson $json, array $listes, string $cleRaison, string $cleLieu): array
    {
        $donnees = [$cleRaison => $json->texte('raison'), $cleLieu => $json->texte('lieu')];
        foreach (self::INSTANCES as $champ => $cle) {
            $valeur = $json->texte($champ);
            if (null !== $valeur && !in_array($valeur, $listes[$cle], true)) {
                throw new ApiStockException($champ . ' : choisissez un nom de la liste (GET /api/stock/panier/instances).');
            }
            $donnees[$cle] = $valeur;
        }

        return $donnees;
    }
}
