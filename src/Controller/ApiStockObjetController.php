<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\StockTag;
use App\Exception\ApiStockException;
use App\Repository\StockRangementRepository;
use App\Repository\StockTagRepository;
use App\Security\Voter\StockVoter;
use App\Service\Api\DonneesJson;
use App\Service\StockFactureService;
use App\Service\StockObjetService;
use App\Service\StockPhotoService;
use App\Service\StockTransfertService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Objets du stock : consultation (STOCK_LIRE), détails d'achat et historique (STOCK_LOGISTIQUE), gestion (STOCK_MODIFIER).
 */
#[Route('/api/stock', name: 'api.stock.', format: 'json')]
#[IsGranted(StockVoter::LIRE)]
#[OA\Tag(name: 'Stock : objets')]
#[OA\Response(response: 401, description: 'Jeton absent ou invalide')]
#[OA\Response(response: 403, description: 'Droits insuffisants')]
final class ApiStockObjetController extends AbstractApiStockController
{
    private const array CHAMPS = [
        'numero',
        'nom',
        'nature',
        'description',
        'sous_rangement',
        'etat',
        'proprietaire',
        'nombre',
        'unite',
        'empruntable',
        'commentaire',
        'etiquettes',
        'largeur',
        'longueur',
        'hauteur',
        'masse',
        'couleur',
        'date_achat',
        'type_achat',
        'garantie_mois',
        'prix_achat',
        'responsable_achat',
    ];

    private const array EXEMPLE = [
        'id' => 12,
        'numero' => 'LOG-ORAN2-OB001',
        'nom' => 'Lanterne',
        'nature' => 'RP',
        'localisation' => ['id' => 8, 'code' => 'ORAN2', 'nom' => 'Condé - Orangerie 2'],
        'rangement' => ['id' => 24, 'code' => 'OB'],
        'etat' => 'Bon état',
        'statut' => 'En stock',
        'nombre' => 5,
        'emprunte' => 2,
        'disponible' => 3,
        'unite' => 'U',
        'empruntable' => true,
    ];

    #[OA\Get(
        summary: 'Valeurs acceptées et droits de l’utilisateur',
        description: 'STOCK_LIRE. Listes à proposer dans un formulaire, étiquettes par famille, et ce que l’utilisateur a le droit de faire.',
    )]
    #[OA\Response(response: 200, description: 'Référentiel')]
    #[Route('/referentiel', name: 'referentiel', methods: ['GET'])]
    public function referentiel(StockTagRepository $etiquettes): JsonResponse
    {
        return $this->json([
            'droits' => [
                'administrer' => $this->isGranted(StockVoter::ADMIN),
                'logistique' => $this->isGranted(StockVoter::LOGISTIQUE),
                'emprunter' => $this->isGranted(StockVoter::EMPRUNTER),
            ],
            'types_objet' => StockObjetService::FAMILLES,
            'natures' => StockObjet::NATURES_AUTORISEES,
            'etats' => StockObjet::ETATS_AUTORISES,
            'statuts' => StockObjet::STATUTS_AUTORISES,
            'unites' => StockObjet::UNITES_AUTORISEES,
            'couleurs' => StockObjet::COULEURS,
            'types_achat' => array_values(StockObjet::TYPES_ACHAT),
            'types_rangement' => StockRangement::TYPES,
            'etiquettes' => array_map($this->presentation->etiquette(...), $etiquettes->parFamille(activesSeulement: true)),
        ]);
    }

    #[OA\Get(summary: 'Rechercher des objets', description: 'STOCK_LIRE. Triés par numéro, 25 par page.', parameters: [
        new OA\Parameter(name: 'q', in: 'query', description: 'Texte cherché dans le numéro, le nom et la description', schema: new OA\Schema(type: 'string')),
        new OA\Parameter(name: 'localisation', in: 'query', description: 'Id', schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'rangement', in: 'query', description: 'Id', schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'etiquette', in: 'query', description: 'Id', schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'nature', in: 'query', schema: new OA\Schema(type: 'string')),
        new OA\Parameter(name: 'etat', in: 'query', schema: new OA\Schema(type: 'string')),
        new OA\Parameter(name: 'statut', in: 'query', schema: new OA\Schema(type: 'string')),
        new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', default: 1, minimum: 1)),
    ])]
    #[OA\Response(response: 200, description: 'Page d’objets', content: new OA\JsonContent(example: ['page' => 1, 'limit' => 25, 'total' => 1, 'items' => [self::EXEMPLE]]))]
    #[Route('/objets', name: 'objets', methods: ['GET'])]
    public function liste(Request $request): JsonResponse
    {
        return $this->repondre(function () use ($request): JsonResponse {
            $filtres = [];
            foreach (['q', 'nature', 'etat', 'statut'] as $champ) {
                $filtres[$champ] = $request->query->getString($champ);
            }
            foreach (['localisation' => StockLocalisation::class, 'rangement' => StockRangement::class, 'etiquette' => StockTag::class] as $champ => $classe) {
                if ($request->query->has($champ)) {
                    $filtres['etiquette' === $champ ? 'tag' : $champ] = $this->charger($classe, $request->query->getInt($champ), $champ . ' : identifiant inconnu.', 422);
                }
            }
            $resultat = $this->recherche->rechercherObjets($filtres, $this->page($request));

            return $this->pagine($resultat, array_map(fn (array $ligne): array => $this->presentation->resume($ligne['objet'], $ligne), $resultat['lignes']));
        });
    }

    #[OA\Get(summary: 'Fiche d’un objet', description: 'STOCK_LIRE. Le bloc `achat` n’est présent qu’avec STOCK_LOGISTIQUE. `modifiable` indique si l’utilisateur peut modifier cet objet.')]
    #[OA\Response(response: 200, description: 'Objet')]
    #[OA\Response(response: 404, description: 'Objet introuvable')]
    #[Route('/objets/{id}', name: 'objet', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function fiche(int $id): JsonResponse
    {
        return $this->repondre(fn (): JsonResponse => $this->json($this->presentation->objet($this->objet($id))));
    }

    #[OA\Post(
        summary: 'Créer un objet',
        description: 'STOCK_MODIFIER sur la localisation. Obligatoires : `localisation`, `nom`, `proprietaire`, et `type` (LOG, OBJ, COS, DEC ; numéro attribué automatiquement) ou `numero`. Sans `rangement`, l’objet est hors rangement (NA).',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(example: [
            'type' => 'LOG',
            'localisation' => 8,
            'rangement' => 24,
            'nom' => 'Lanterne',
            'proprietaire' => 'Eveoniris',
            'nature' => 'RP',
            'nombre' => 5,
            'etiquettes' => [3, 14],
            'largeur' => 12.5,
            'couleur' => 'Noir',
            'date_achat' => '2026-11-02',
            'type_achat' => 'Occasion',
            'prix_achat' => 24.9,
        ])),
    )]
    #[OA\Response(response: 201, description: 'Objet créé (fiche complète)')]
    #[OA\Response(response: 422, description: 'Donnée refusée : le message nomme le champ')]
    #[Route('/objets', name: 'objet.creer', methods: ['POST'])]
    public function creer(Request $request, StockObjetService $objets, StockRangementRepository $rangements): JsonResponse
    {
        return $this->repondre(function () use ($request, $objets, $rangements): JsonResponse {
            $json = DonneesJson::depuis($request, [...self::CHAMPS, 'type', 'localisation', 'rangement']);
            $localisation = $this->charger(StockLocalisation::class, $json->requis('localisation', $json->entier('localisation')), 'localisation : identifiant inconnu.', 422);
            $this->exigerModification($localisation);

            $rangement = null === $json->entier('rangement')
                ? $rangements->findOneByCodeEtLocalisation(StockRangement::HORS_RANGEMENT, $localisation)
                : $this->charger(StockRangement::class, $json->entier('rangement'), 'rangement : identifiant inconnu.', 422);
            if (null === $json->texte('numero')) {
                $json->requis('type', $json->texte('type'));
            }

            $objet = $objets->creer(
                $this->champs($json)
                + [
                    'famille' => $json->texte('type'),
                    'localisation' => $localisation,
                    'rangement' => $rangement,
                    'nature' => 'HRP',
                    'etat' => 'Bon état',
                    'nombre' => 1,
                    'unite' => 'U',
                    'empruntable' => true,
                ],
                $json->identifiants('etiquettes'),
            );

            return $this->json($this->presentation->objet($objet), 201);
        });
    }

    #[OA\Patch(
        summary: 'Modifier un objet',
        description: 'STOCK_MODIFIER. Seuls les champs envoyés changent ; `null` vide un champ facultatif. `etiquettes` remplace toute la liste. La localisation et le rangement se changent par un transfert.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(example: ['nombre' => 4, 'etat' => 'Abîmé réparable', 'couleur' => null])),
    )]
    #[OA\Response(response: 200, description: 'Fiche à jour')]
    #[OA\Response(response: 404, description: 'Objet introuvable')]
    #[OA\Response(response: 422, description: 'Donnée refusée')]
    #[Route('/objets/{id}', name: 'objet.modifier', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function modifier(int $id, Request $request, StockObjetService $objets): JsonResponse
    {
        return $this->repondre(function () use ($id, $request, $objets): JsonResponse {
            $objet = $this->objet($id);
            $this->exigerModification($objet);
            $json = DonneesJson::depuis($request, [...self::CHAMPS, 'statut']);
            $donnees = $this->champs($json);
            if ($json->contient('statut')) {
                $donnees['statut'] = $json->requis('statut', $json->texte('statut'));
            }
            $objets->modifier($objet, $donnees, $json->contient('etiquettes') ? $json->identifiants('etiquettes') : null);

            return $this->json($this->presentation->objet($objet));
        });
    }

    #[OA\Post(
        summary: 'Transférer un objet',
        description: 'STOCK_MODIFIER sur l’objet. Toute la quantité : la fiche change de place. Une partie : une nouvelle fiche est créée, `nouveau_numero` est alors obligatoire. Sans `rangement`, l’objet arrive hors rangement (NA).',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(example: [
            'quantite' => 2,
            'localisation' => 4,
            'rangement' => 310,
            'nouveau_numero' => 'LOG-CONT3-AB001',
            'commentaire' => 'Prêt pour le GN',
        ])),
    )]
    #[OA\Response(response: 200, description: 'Fiche de l’objet à l’arrivée')]
    #[OA\Response(response: 404, description: 'Objet introuvable')]
    #[OA\Response(response: 422, description: 'Transfert refusé (quantité non disponible, numéro déjà pris…)')]
    #[Route('/objets/{id}/transfert', name: 'objet.transferer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function transferer(int $id, Request $request, StockTransfertService $transferts, StockRangementRepository $rangements): JsonResponse
    {
        return $this->repondre(function () use ($id, $request, $transferts, $rangements): JsonResponse {
            $objet = $this->objet($id);
            $this->exigerModification($objet);
            $json = DonneesJson::depuis($request, ['quantite', 'localisation', 'rangement', 'nouveau_numero', 'commentaire']);
            $localisation = $this->charger(StockLocalisation::class, $json->requis('localisation', $json->entier('localisation')), 'localisation : identifiant inconnu.', 422);
            $rangement = null === $json->entier('rangement')
                ? $rangements->findOneByCodeEtLocalisation(StockRangement::HORS_RANGEMENT, $localisation)
                : $this->charger(StockRangement::class, $json->entier('rangement'), 'rangement : identifiant inconnu.', 422);
            $mouvement = $transferts->transferer(
                $objet,
                $json->requis('quantite', $json->entier('quantite')),
                $localisation,
                $rangement,
                $this->utilisateur(),
                $json->texte('nouveau_numero', 45),
                $json->texte('commentaire'),
            );

            return $this->json($this->presentation->objet($mouvement->getObjetDestination() ?? $objet));
        });
    }

    #[OA\Get(summary: 'Historique d’un objet', description: 'STOCK_LOGISTIQUE. Création, modifications et transferts, du plus récent au plus ancien.')]
    #[OA\Response(response: 200, description: 'Lignes de l’historique')]
    #[OA\Response(response: 404, description: 'Objet introuvable')]
    #[IsGranted(StockVoter::LOGISTIQUE)]
    #[Route('/objets/{id}/historique', name: 'objet.historique', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function historique(int $id): JsonResponse
    {
        return $this->repondre(fn (): JsonResponse => $this->json(['items' => array_map($this->presentation->mouvement(...), $this->recherche->historiqueObjet($this->objet($id)))]));
    }

    #[OA\Get(summary: 'Photo d’un objet', description: 'STOCK_LIRE. Image JPEG, PNG ou WebP.')]
    #[OA\Response(response: 200, description: 'Image')]
    #[OA\Response(response: 404, description: 'Objet introuvable ou sans photo')]
    #[Route('/objets/{id}/photo', name: 'objet.photo', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function photo(int $id, StockPhotoService $photos): Response
    {
        $objet = $this->entityManager->find(StockObjet::class, $id);

        return $this->fichier(null === $objet ? null : $photos->chemin($objet), StockPhotoService::TYPES);
    }

    #[OA\Post(
        summary: 'Ajouter ou remplacer la photo',
        description: 'STOCK_MODIFIER. Envoi `multipart/form-data`, champ `photo` : JPEG, PNG ou WebP, 10 Mo au maximum.',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(required: ['photo'], properties: [new OA\Property(property: 'photo', type: 'string', format: 'binary')])),
        ),
    )]
    #[OA\Response(response: 200, description: 'Fiche à jour')]
    #[OA\Response(response: 404, description: 'Objet introuvable')]
    #[OA\Response(response: 422, description: 'Image refusée')]
    #[Route('/objets/{id}/photo', name: 'objet.photo.envoyer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function envoyerPhoto(int $id, Request $request, StockPhotoService $photos, StockObjetService $objets): JsonResponse
    {
        return $this->repondre(function () use ($id, $request, $photos, $objets): JsonResponse {
            $objet = $this->objet($id);
            $this->exigerModification($objet);
            $fichier = $request->files->get('photo');
            $photos->enregistrer($objet, $fichier instanceof UploadedFile ? $fichier : null);
            $objets->modifier($objet, [], null, fichierChange: true);

            return $this->json($this->presentation->objet($objet));
        });
    }

    #[OA\Get(summary: 'Facture d’un objet', description: 'STOCK_LOGISTIQUE. PDF ou image.')]
    #[OA\Response(response: 200, description: 'Fichier')]
    #[OA\Response(response: 404, description: 'Objet introuvable ou sans facture')]
    #[IsGranted(StockVoter::LOGISTIQUE)]
    #[Route('/objets/{id}/facture', name: 'objet.facture', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function facture(int $id, StockFactureService $factures): Response
    {
        $objet = $this->entityManager->find(StockObjet::class, $id);

        return $this->fichier(null === $objet ? null : $factures->chemin($objet), StockFactureService::TYPES);
    }

    #[OA\Get(summary: 'Journal des mouvements', description: 'STOCK_LOGISTIQUE. Transferts, créations et modifications de tous les objets, 25 par page.', parameters: [
        new OA\Parameter(name: 'q', in: 'query', description: 'Numéro ou nom d’objet', schema: new OA\Schema(type: 'string')),
        new OA\Parameter(name: 'type', in: 'query', schema: new OA\Schema(type: 'string', enum: ['Transfert', 'Création', 'Modification'])),
        new OA\Parameter(name: 'du', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
        new OA\Parameter(name: 'au', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
        new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', default: 1, minimum: 1)),
    ])]
    #[OA\Response(response: 200, description: 'Page de mouvements')]
    #[OA\Response(response: 422, description: 'Date invalide')]
    #[IsGranted(StockVoter::LOGISTIQUE)]
    #[Route('/mouvements', name: 'mouvements', methods: ['GET'])]
    public function mouvements(Request $request): JsonResponse
    {
        return $this->repondre(function () use ($request): JsonResponse {
            $filtres = ['q' => $request->query->getString('q'), 'type' => $request->query->getString('type')];
            foreach (['du', 'au'] as $champ) {
                $valeur = $request->query->getString($champ);
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);
                if ('' !== $valeur && (false === $date || $date->format('Y-m-d') !== $valeur)) {
                    throw new ApiStockException($champ . ' : date attendue, au format AAAA-MM-JJ.');
                }
                $filtres[$champ] = false === $date ? null : $date;
            }
            $resultat = $this->recherche->rechercherMouvements($filtres, $this->page($request));
            $items = array_map(
                fn (array $l): array => ['objet' => ['id' => $l['objet']->getId(), 'numero' => $l['objet']->getNumero(), 'nom' => $l['objet']->getNom()]] + $this->presentation->mouvement($l),
                $resultat['lignes'],
            );

            return $this->pagine($resultat, $items);
        });
    }

    private function objet(int $id): StockObjet
    {
        return $this->charger(StockObjet::class, $id, 'Objet introuvable.');
    }

    /**
     * Champs envoyés, sous les noms attendus par StockObjetService. Un champ absent n'est pas dans le résultat.
     *
     * @return array<string, mixed>
     */
    private function champs(DonneesJson $json): array
    {
        $lecture = [
            'numero' => static fn (): string => (string) $json->texte('numero', 45),
            'nom' => static fn (): string => (string) $json->texte('nom', 100),
            'nature' => static fn (): string => (string) $json->texte('nature'),
            'description' => static fn (): ?string => $json->texte('description'),
            'sousRangement' => static fn (): ?string => $json->texte('sous_rangement', 100),
            'etat' => static fn (): string => (string) $json->texte('etat'),
            'proprietaire' => static fn (): string => (string) $json->texte('proprietaire', 100),
            'nombre' => static fn (): ?int => $json->entier('nombre'),
            'unite' => static fn (): string => (string) $json->texte('unite'),
            'empruntable' => static fn (): bool => $json->requis('empruntable', $json->booleen('empruntable')),
            'commentaire' => static fn (): ?string => $json->texte('commentaire'),
            'largeur' => static fn (): ?string => $json->decimal('largeur', 999_999, 1),
            'longueur' => static fn (): ?string => $json->decimal('longueur', 999_999, 1),
            'hauteur' => static fn (): ?string => $json->decimal('hauteur', 999_999, 1),
            'masse' => static fn (): ?string => $json->decimal('masse', 99_999, 3),
            'couleur' => static fn (): ?string => $json->texte('couleur'),
            'dateAchat' => static function () use ($json): ?\DateTimeImmutable {
                $date = $json->date('date_achat');
                if (null !== $date && $date > new \DateTimeImmutable('today')) {
                    throw new ApiStockException('date_achat : la date ne peut pas être dans le futur.');
                }

                return $date;
            },
            'typeAchat' => static fn (): ?string => $json->texte('type_achat'),
            'dureeGarantie' => static fn (): ?int => $json->entier('garantie_mois'),
            'prixAchat' => static fn (): ?string => $json->decimal('prix_achat', 9_999_999, 2),
            'responsableAchat' => static fn (): ?string => $json->texte('responsable_achat', 150),
        ];
        $noms = [
            'sousRangement' => 'sous_rangement',
            'dateAchat' => 'date_achat',
            'typeAchat' => 'type_achat',
            'dureeGarantie' => 'garantie_mois',
            'prixAchat' => 'prix_achat',
            'responsableAchat' => 'responsable_achat',
        ];

        $donnees = [];
        foreach ($lecture as $champ => $lire) {
            if ($json->contient($noms[$champ] ?? $champ)) {
                $donnees[$champ] = $lire();
            }
        }

        return $donnees;
    }

    /**
     * @param array<string, string> $types type MIME => extension
     */
    private function fichier(?string $chemin, array $types): Response
    {
        if (null === $chemin) {
            return $this->json(['error' => 'Fichier introuvable.'], 404);
        }

        $reponse = new BinaryFileResponse($chemin, public: false);
        $reponse->headers->set('Content-Type', (string) array_search(pathinfo($chemin, PATHINFO_EXTENSION), $types, true));
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');

        return $reponse;
    }
}
