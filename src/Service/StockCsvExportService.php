<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\StockTag;
use App\Repository\StockLocalisationRepository;
use App\Repository\StockObjetRepository;
use App\Repository\StockRangementRepository;
use App\Repository\StockTagRepository;

/**
 * Export CSV des localisations, des rangements, des étiquettes et des objets. Les fichiers se réimportent tels quels (StockCsvImportService).
 */
final readonly class StockCsvExportService
{
    public function __construct(
        private StockLocalisationRepository $localisations,
        private StockRangementRepository $rangements,
        private StockObjetRepository $objets,
        private StockTagRepository $tags,
    ) {
    }

    /**
     * @param list<int>|null $localisations pour les objets : identifiants des localisations à exporter, null pour toutes
     */
    public function exporter(string $type, ?array $localisations = null): string
    {
        $lignes = match ($type) {
            'localisations' => array_map(self::ligneLocalisation(...), $this->localisations->findBy([], ['code' => 'ASC'])),
            'rangements' => array_map(
                self::ligneRangement(...),
                $this->rangements
                    ->createQueryBuilder('r')
                    ->join('r.localisation', 'l')
                    ->addSelect('l')
                    ->orderBy('l.code')
                    ->addOrderBy('r.code')
                    ->getQuery()
                    ->getResult(),
            ),
            'etiquettes' => array_map(self::ligneTag(...), $this->tags->parFamille(activesSeulement: false)),
            'objets' => array_map(self::ligneObjet(...), $this->objets($localisations)),
            default => throw new \InvalidArgumentException('Type d’export inconnu.'),
        };

        return InterJeuExportFichier::csv([array_values(StockCsvFormat::COLONNES[$type]), ...array_map(array_values(...), array_values($lignes))]);
    }

    /**
     * @return list<array{localisation: StockLocalisation, objets: int}> toutes les localisations, avec leur nombre de fiches d'objets
     */
    public function nombresObjets(): array
    {
        $nombres = array_column(
            $this->objets
                ->createQueryBuilder('o')
                ->select('IDENTITY(o.localisation) AS id, COUNT(o.id) AS nombre')
                ->groupBy('o.localisation')
                ->getQuery()
                ->getArrayResult(),
            'nombre',
            'id',
        );

        return array_map(static fn (StockLocalisation $l): array => ['localisation' => $l, 'objets' => (int) ($nombres[(int) $l->getId()] ?? 0)], $this->localisations->findBy([], ['code' => 'ASC']));
    }

    /**
     * @param list<int>|null $localisations
     *
     * @return list<StockObjet>
     */
    private function objets(?array $localisations): array
    {
        $requete = $this->objets
            ->createQueryBuilder('o')
            ->join('o.localisation', 'l')
            ->leftJoin('o.rangement', 'r')
            ->leftJoin('o.tags', 't')
            ->leftJoin('o.responsableAchat', 'u')
            ->leftJoin('u.etatCivil', 'e')
            ->addSelect('l', 'r', 't', 'u', 'e')
            ->orderBy('o.numero');
        if (null !== $localisations) {
            $requete->where('l.id IN (:localisations)')->setParameter('localisations', $localisations);
        }

        return $requete->getQuery()->getResult();
    }

    /** @return array<string, string> */
    public static function ligneLocalisation(StockLocalisation $localisation): array
    {
        return self::normaliser([
            'code' => $localisation->getCode(),
            'nom' => $localisation->getNom(),
            'description' => $localisation->getDescription(),
            'actif' => $localisation->isActif() ? 'oui' : 'non',
        ]);
    }

    /** @return array<string, string> */
    public static function ligneRangement(StockRangement $rangement): array
    {
        return self::normaliser([
            'localisation' => $rangement->getLocalisation()?->getCode(),
            'code' => $rangement->getCode(),
            'type' => $rangement->getType(),
            'couleur' => $rangement->getCouleur(),
            'commentaire' => $rangement->getDescription(),
            'actif' => $rangement->isActif() ? 'oui' : 'non',
        ]);
    }

    /** @return array<string, string> */
    public static function ligneTag(StockTag $tag): array
    {
        return self::normaliser([
            'famille' => $tag->getFamille(),
            'nom' => $tag->getNom(),
            'description' => $tag->getDescription(),
            'actif' => $tag->isActif() ? 'oui' : 'non',
        ]);
    }

    /** @return array<string, string> */
    public static function ligneObjet(StockObjet $objet): array
    {
        $tags = $objet
            ->getTags()
            ->map(self::libelleTag(...))
            ->getValues();
        sort($tags);
        $compte = $objet->getResponsableAchat();

        return self::normaliser([
            'numero' => $objet->getNumero(),
            'nom' => $objet->getNom(),
            'nature' => $objet->getNature(),
            'description' => $objet->getDescription(),
            'localisation' => $objet->getLocalisation()?->getCode(),
            'rangement' => $objet->getRangement()?->getCode(),
            'sousRangement' => $objet->getSousRangement(),
            'etat' => $objet->getEtat(),
            // « Emprunté » se déduit des dossiers : seul « Hors stock » est un choix.
            'statut' => 'Hors stock' === $objet->getStatut() ? 'Hors stock' : 'En stock',
            'commentaire' => $objet->getCommentaire(),
            'proprietaire' => $objet->getProprietaire(),
            'nombre' => (string) $objet->getNombre(),
            'unite' => $objet->getUnite(),
            'empruntable' => $objet->isEmpruntable() ? 'oui' : 'non',
            'tags' => implode(StockCsvFormat::SEPARATEUR_TAGS, $tags),
            'lastStock' => $objet->getLastStock()?->format('d/m/Y'),
            'largeur' => $objet->getLargeur(),
            'longueur' => $objet->getLongueur(),
            'hauteur' => $objet->getHauteur(),
            'masse' => $objet->getMasse(),
            'couleur' => $objet->getCouleur(),
            'dateAchat' => $objet->getDateAchat()?->format('d/m/Y'),
            'typeAchat' => $objet->getTypeAchat(),
            'dureeGarantie' => null === $objet->getDureeGarantie() ? null : (string) $objet->getDureeGarantie(),
            'prixAchat' => $objet->getPrixAchat(),
            'responsableAchat' => null === $compte ? $objet->getResponsableAchatNom() : StockPersonneService::nom($compte),
        ]);
    }

    /** « Famille : Nom », car le même nom peut exister dans deux familles. */
    public static function libelleTag(StockTag $tag): string
    {
        return (null === $tag->getFamille() ? '' : $tag->getFamille() . ' : ') . $tag->getNom();
    }

    /**
     * @param array<string, string|null> $ligne
     *
     * @return array<string, string>
     */
    private static function normaliser(array $ligne): array
    {
        $normalisee = [];
        foreach ($ligne as $cle => $valeur) {
            try {
                $normalisee[$cle] = StockCsvFormat::normaliser($cle, (string) $valeur);
            } catch (\InvalidArgumentException) {
                // Ancienne valeur refusée aujourd'hui : elle est exportée telle quelle.
                $normalisee[$cle] = (string) $valeur;
            }
        }

        return $normalisee;
    }
}
