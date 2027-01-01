<?php

declare(strict_types=1);

namespace App\Service\Api;

use App\Entity\StockEmprunt;
use App\Entity\StockLocalisation;
use App\Entity\StockMouvement;
use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\StockPanierObjet;
use App\Entity\StockRangement;
use App\Entity\StockTag;
use App\Security\Voter\StockVoter;
use App\Service\StockFactureService;
use App\Service\StockPersonneService;
use App\Service\StockPhotoService;
use App\Service\StockRechercheService;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Forme JSON des données du stock. Ce qui dépend des droits (achat, droit de modifier) est décidé ici.
 */
final readonly class StockApiPresentation
{
    public function __construct(
        private Security $securite,
        private StockRechercheService $recherche,
        private StockPhotoService $photos,
        private StockFactureService $factures,
    ) {
    }

    /**
     * @param array{empruntee: int, disponible: int, demandee: int, statutAffiche: string}|null $quantites
     *
     * @return array<string, mixed>
     */
    public function resume(StockObjet $objet, ?array $quantites = null): array
    {
        $quantites ??= $this->recherche->quantitesObjet($objet);

        return [
            'id' => $objet->getId(),
            'numero' => $objet->getNumero(),
            'nom' => $objet->getNom(),
            'nature' => $objet->getNature(),
            'localisation' => $this->localisationCourte($objet->getLocalisation()),
            'rangement' => $this->rangementCourt($objet->getRangement()),
            'etat' => $objet->getEtat(),
            'statut' => $quantites['statutAffiche'],
            'nombre' => $objet->getNombre(),
            'emprunte' => $quantites['empruntee'],
            'disponible' => $quantites['disponible'],
            'demande' => $quantites['demandee'],
            'unite' => $objet->getUnite(),
            'empruntable' => true === $objet->isEmpruntable(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function objet(StockObjet $objet): array
    {
        $decimal = static fn (?string $valeur): ?float => null === $valeur ? null : (float) $valeur;
        $fiche = $this->resume($objet)
        + [
            'description' => $objet->getDescription(),
            'commentaire' => $objet->getCommentaire(),
            'proprietaire' => $objet->getProprietaire(),
            'sous_rangement' => $objet->getSousRangement(),
            'etiquettes' => array_values(
                $objet
                    ->getTags()
                    ->map($this->etiquette(...))
                    ->toArray(),
            ),
            'caracteristiques' => [
                'largeur' => $decimal($objet->getLargeur()),
                'longueur' => $decimal($objet->getLongueur()),
                'hauteur' => $decimal($objet->getHauteur()),
                'masse' => $decimal($objet->getMasse()),
                'couleur' => $objet->getCouleur(),
            ],
            'photo' => null !== $this->photos->chemin($objet),
            'modifiable' => $this->securite->isGranted(StockVoter::MODIFIER, $objet),
        ];
        if (!$this->securite->isGranted(StockVoter::LOGISTIQUE)) {
            return $fiche;
        }

        $responsable = $objet->getResponsableAchat();

        return $fiche
        + [
            'achat' => [
                'date' => $objet->getDateAchat()?->format('Y-m-d'),
                'type' => $objet->getTypeAchat(),
                'garantie_mois' => $objet->getDureeGarantie(),
                'fin_garantie' => $objet->getFinGarantie()?->format('Y-m-d'),
                'prix' => $decimal($objet->getPrixAchat()),
                'responsable' => null === $responsable ? $objet->getResponsableAchatNom() : StockPersonneService::nom($responsable),
                'facture' => null !== $this->factures->chemin($objet),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function etiquette(StockTag $tag): array
    {
        return ['id' => $tag->getId(), 'nom' => $tag->getNom(), 'famille' => $tag->getFamille()];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function localisationCourte(?StockLocalisation $localisation): ?array
    {
        return null === $localisation ? null : ['id' => $localisation->getId(), 'code' => $localisation->getCode(), 'nom' => $localisation->getNom()];
    }

    /**
     * @return array<string, mixed>
     */
    public function localisation(StockLocalisation $localisation): array
    {
        return (
            (array) $this->localisationCourte($localisation)
            + [
                'description' => $localisation->getDescription(),
                'actif' => true === $localisation->isActif(),
                'modifiable' => $this->securite->isGranted(StockVoter::MODIFIER, $localisation),
            ]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function rangementCourt(?StockRangement $rangement): ?array
    {
        return null === $rangement ? null : ['id' => $rangement->getId(), 'code' => $rangement->getCode()];
    }

    /**
     * @return array<string, mixed>
     */
    public function rangement(StockRangement $rangement, int $nombreObjets): array
    {
        return [
            'id' => $rangement->getId(),
            'code' => $rangement->getCode(),
            'type' => $rangement->getType(),
            'couleur' => $rangement->getCouleur(),
            'commentaire' => $rangement->getDescription(),
            'actif' => true === $rangement->isActif(),
            'localisation' => $this->localisationCourte($rangement->getLocalisation()),
            'objets' => $nombreObjets,
        ];
    }

    /**
     * Ligne de l'historique d'un objet ou du journal des mouvements.
     *
     * @param array{date: \DateTimeImmutable, heure: bool, action: string, utilisateur: string, mouvement: StockMouvement|null} $ligne
     *
     * @return array<string, mixed>
     */
    public function mouvement(array $ligne): array
    {
        $mouvement = $ligne['mouvement'];
        $lieu = fn (?StockLocalisation $l, ?StockRangement $r): array => ['localisation' => $this->localisationCourte($l), 'rangement' => $this->rangementCourt($r)];

        return [
            'date' => $ligne['date']->format($ligne['heure'] ? \DateTimeInterface::ATOM : 'Y-m-d'),
            'type' => $ligne['action'],
            'responsable' => '—' === $ligne['utilisateur'] ? null : $ligne['utilisateur'],
            'transfert' => null === $mouvement
                ? null
                : [
                    'quantite' => $mouvement->getQuantite(),
                    'de' => $lieu($mouvement->getLocalisationOrigine(), $mouvement->getRangementOrigine()),
                    'vers' => $lieu($mouvement->getLocalisationDestination(), $mouvement->getRangementDestination()),
                    'objet_destination' => $mouvement->getObjetDestination()?->getId(),
                    'commentaire' => $mouvement->getCommentaire(),
                ],
        ];
    }

    /**
     * Sans l'adresse, la pièce d'identité ni la caution : elles restent sur le site.
     *
     * @return array<string, mixed>
     */
    public function dossier(StockEmprunt $emprunt): array
    {
        $lignes = [];
        foreach ($emprunt->getStockEmpruntObjets() as $ligne) {
            $objet = $ligne->getObjet();
            $lignes[] = [
                'id' => $ligne->getId(),
                'objet' => null === $objet ? null : ['id' => $objet->getId(), 'numero' => $objet->getNumero(), 'nom' => $objet->getNom()],
                'empruntee' => $ligne->getQuantiteEmpruntee(),
                'retournee' => $ligne->getQuantiteRetournee(),
                'restante' => $ligne->getQuantiteRestante(),
            ];
        }
        $responsable = $emprunt->getResponsablePretSortie();

        return [
            'type' => 'dossier',
            'id' => $emprunt->getId(),
            'numero' => $emprunt->getNumeroDossier(),
            'statut' => $emprunt->getStatutDossier(),
            'emprunteur' => ['nom' => $emprunt->getNomEmprunteur(), 'telephone' => $emprunt->getTelephone(), 'email' => $emprunt->getEmail()],
            'responsable_sortie' => $emprunt->getResponsableSortieNom() ?? (null === $responsable ? null : StockPersonneService::nom($responsable)),
            'raison' => $emprunt->getRaisonEmprunt(),
            'lieu' => $emprunt->getLieuUtilisation(),
            'date_emprunt' => $emprunt->getDateEmprunt()?->format('Y-m-d'),
            'date_retour_prevue' => $emprunt->getDateRetourPrevue()?->format('Y-m-d'),
            'date_retour_effective' => $emprunt->getDateRetourEffective()?->format('Y-m-d'),
            'commentaire' => $emprunt->getCommentaire(),
            'lignes' => $lignes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function lignePanier(StockPanierObjet $ligne): array
    {
        $objet = $ligne->getObjet();

        return [
            'id' => $ligne->getId(),
            'objet' => null === $objet ? null : ['id' => $objet->getId(), 'numero' => $objet->getNumero(), 'nom' => $objet->getNom()],
            'quantite' => $ligne->getQuantite(),
            'disponible' => null === $objet ? 0 : $this->recherche->quantitesObjet($objet)['disponible'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function demande(StockPanier $demande): array
    {
        $lignes = [];
        foreach ($demande->getLignes() as $ligne) {
            $lignes[] = $this->lignePanier($ligne)
            + [
                'raison' => $ligne->getRaisonEmprunt() ?? $demande->getRaisonEmprunt(),
                'lieu' => $ligne->getLieuUtilisation() ?? $demande->getLieuUtilisation(),
            ];
        }

        return [
            'type' => 'demande',
            'id' => $demande->getId(),
            'numero' => $demande->getNumeroDemande(),
            'statut' => $demande->getStatut(),
            'emprunteur' => ['nom' => $demande->getNomEmprunteur(), 'telephone' => $demande->getTelephone(), 'email' => $demande->getEmail()],
            'date_demande' => $demande->getDateDemande()?->format(\DateTimeInterface::ATOM),
            'date_retour_prevue' => $demande->getDateRetourPrevue()?->format('Y-m-d'),
            'commentaire' => $demande->getCommentaire(),
            'motif_refus' => $demande->getMotifRefus(),
            'dossier' => $demande->getEmprunt()?->getId(),
            'lignes' => $lignes,
        ];
    }
}
