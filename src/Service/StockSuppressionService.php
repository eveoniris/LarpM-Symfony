<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockEmpruntObjet;
use App\Entity\StockLocalisation;
use App\Entity\StockMouvement;
use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\StockPanierObjet;
use App\Entity\StockRangement;
use App\Entity\StockTag;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Suppression en masse d'objets, d'étiquettes, et au besoin des localisations vidées avec leurs rangements.
 *
 * - Un objet présent dans un dossier ou une demande d'emprunt est conservé : le dossier en a besoin.
 * - Une étiquette encore portée par un objet est conservée.
 * - Une localisation n'est supprimée que si plus aucun objet ni mouvement n'y fait référence.
 * - Une sauvegarde est écrite et relue sur le serveur AVANT la moindre suppression (StockSauvegardeService).
 */
final readonly class StockSuppressionService
{
    use StockTransactionTrait;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockSauvegardeService $sauvegardes,
        private StockLocalisationService $localisations,
        private StockTagService $etiquettes,
        private StockPhotoService $photos,
        private StockFactureService $factures,
    ) {
    }

    /**
     * @param list<int> $localisations
     *
     * @return list<int> identifiants des objets rangés dans ces localisations
     */
    public function objetsDesLocalisations(array $localisations): array
    {
        return $this->ids('SELECT o.id FROM ' . StockObjet::class . ' o WHERE o.localisation IN (:ids)', $localisations);
    }

    /**
     * Ce qui partira et ce qui restera, sans rien modifier.
     *
     * @param list<int> $objets        objets choisis
     * @param list<int> $localisations localisations à supprimer aussi, avec leurs rangements
     * @param list<int> $tags          étiquettes choisies
     *
     * @return array{objets: list<StockObjet>, conserves: list<array{objet: StockObjet, raison: string}>, localisations: list<array{localisation: StockLocalisation, rangements: int}>, localisationsConservees: list<array{localisation: StockLocalisation, raison: string}>, tags: list<StockTag>, tagsConserves: list<array{tag: StockTag, objets: int}>, mouvements: int, paniers: int}
     */
    public function analyser(array $objets, array $localisations = [], array $tags = []): array
    {
        $dossiers = array_flip($this->ids('SELECT DISTINCT IDENTITY(l.objet) FROM ' . StockEmpruntObjet::class . ' l WHERE l.objet IN (:ids)', $objets));
        $demandes = array_flip($this->ids('SELECT DISTINCT IDENTITY(l.objet) FROM ' . StockPanierObjet::class . ' l JOIN l.panier p WHERE l.objet IN (:ids) AND p.statut <> :brouillon', $objets, [
            'brouillon' => StockPanier::STATUT_EN_COURS,
        ]));

        $supprimables = [];
        $conserves = [];
        foreach ($this->entityManager->getRepository(StockObjet::class)->findBy(['id' => $objets], ['numero' => 'ASC']) as $objet) {
            if (isset($dossiers[(int) $objet->getId()])) {
                $conserves[] = ['objet' => $objet, 'raison' => 'présent dans un dossier d’emprunt'];
            } elseif (isset($demandes[(int) $objet->getId()])) {
                $conserves[] = ['objet' => $objet, 'raison' => 'présent dans une demande d’emprunt'];
            } else {
                $supprimables[] = $objet;
            }
        }
        $ids = self::identifiants($supprimables);

        $aSupprimer = [];
        $gardees = [];
        foreach ($this->entityManager->getRepository(StockLocalisation::class)->findBy(['id' => $localisations], ['code' => 'ASC']) as $localisation) {
            $restants = \count(array_diff($this->objetsDesLocalisations([(int) $localisation->getId()]), $ids));
            $mouvements = $this->compter(
                'SELECT COUNT(m.id) FROM '
                . StockMouvement::class
                . ' m WHERE (m.localisationOrigine = :l OR m.localisationDestination = :l) AND m.objetOrigine NOT IN (:ids) AND m.objetDestination NOT IN (:ids)',
                $ids,
                ['l' => $localisation],
            );
            if ($restants > 0) {
                $gardees[] = ['localisation' => $localisation, 'raison' => sprintf('%d objet(s) y restent', $restants)];
            } elseif ($mouvements > 0) {
                $gardees[] = ['localisation' => $localisation, 'raison' => sprintf('%d mouvement(s) d’autres objets y font référence', $mouvements)];
            } else {
                $aSupprimer[] = ['localisation' => $localisation, 'rangements' => $this->entityManager->getRepository(StockRangement::class)->count(['localisation' => $localisation])];
            }
        }

        $tagsSupprimables = [];
        $tagsConserves = [];
        foreach ($this->entityManager->getRepository(StockTag::class)->findBy(['id' => $tags], ['famille' => 'ASC', 'nom' => 'ASC']) as $tag) {
            $utilisations = $this->compter('SELECT COUNT(o.id) FROM ' . StockObjet::class . ' o JOIN o.tags t WHERE t.id IN (:ids)', [(int) $tag->getId()]);
            if ($utilisations > 0) {
                $tagsConserves[] = ['tag' => $tag, 'objets' => $utilisations];
            } else {
                $tagsSupprimables[] = $tag;
            }
        }

        return [
            'objets' => $supprimables,
            'conserves' => $conserves,
            'localisations' => $aSupprimer,
            'localisationsConservees' => $gardees,
            'tags' => $tagsSupprimables,
            'tagsConserves' => $tagsConserves,
            'mouvements' => $this->compter('SELECT COUNT(m.id) FROM ' . StockMouvement::class . ' m WHERE m.objetOrigine IN (:ids) OR m.objetDestination IN (:ids)', $ids),
            'paniers' => $this->compter('SELECT COUNT(l.id) FROM ' . StockPanierObjet::class . ' l WHERE l.objet IN (:ids)', $ids),
        ];
    }

    /**
     * Sauvegarde, puis supprime définitivement. Tout est revérifié : ce qui a été emprunté entre-temps est conservé.
     *
     * @param list<int> $objets
     * @param list<int> $localisations
     * @param list<int> $tags
     *
     * @return array{sauvegarde: string, objets: int, conserves: int, localisations: int, rangements: int, localisationsConservees: int, tags: int, tagsConserves: int}
     */
    public function supprimer(array $objets, array $localisations = [], array $tags = []): array
    {
        $sauvegarde = null;
        $fichiers = [];

        try {
            $bilan = $this->transaction(function (EntityManagerInterface $em) use ($objets, $localisations, $tags, &$sauvegarde, &$fichiers): array {
                // Personne ne peut emprunter ni modifier ces objets pendant l'opération
                $em
                    ->createQuery('SELECT o FROM ' . StockObjet::class . ' o WHERE o.id IN (:ids)')
                    ->setParameter('ids', self::liste($objets))
                    ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                    ->getResult();
                $analyse = $this->analyser($objets, $localisations, $tags);
                if ([] === $analyse['objets'] && [] === $analyse['localisations'] && [] === $analyse['tags']) {
                    throw new \InvalidArgumentException('Il n’y a rien à supprimer : tous les éléments choisis doivent être conservés, ou n’existent plus.');
                }

                $sauvegarde = $this->sauvegardes->creer($analyse['objets']);

                $ids = self::identifiants($analyse['objets']);
                $liees = [
                    'DELETE FROM ' . StockMouvement::class . ' m WHERE m.objetOrigine IN (:ids) OR m.objetDestination IN (:ids)',
                    'DELETE FROM ' . StockPanierObjet::class . ' l WHERE l.objet IN (:ids)',
                ];
                foreach ($liees as $dql) {
                    $em->createQuery($dql)->setParameter('ids', self::liste($ids))->execute();
                }
                foreach ($analyse['objets'] as $objet) {
                    $fichiers[] = [$objet->getPhoto(), $objet->getFacture()];
                    $em->remove($objet);
                }
                $em->flush();

                $rangements = 0;
                foreach ($analyse['localisations'] as ['localisation' => $localisation]) {
                    foreach ($localisation->getStockRangements()->toArray() as $rangement) {
                        $localisation->getStockRangements()->removeElement($rangement);
                        $em->remove($rangement);
                        ++$rangements;
                    }
                    $em->flush();
                    $this->localisations->supprimer($localisation);
                }

                foreach ($analyse['tags'] as $tag) {
                    $this->etiquettes->supprimer($tag);
                }

                return [
                    'sauvegarde' => $sauvegarde,
                    'objets' => \count($ids),
                    'conserves' => \count($analyse['conserves']),
                    'localisations' => \count($analyse['localisations']),
                    'rangements' => $rangements,
                    'localisationsConservees' => \count($analyse['localisationsConservees']),
                    'tags' => \count($analyse['tags']),
                    'tagsConserves' => \count($analyse['tagsConserves']),
                ];
            });
        } catch (\Throwable $e) {
            if (null !== $sauvegarde) {
                $this->sauvegardes->supprimer($sauvegarde);
            }

            throw $e;
        }

        foreach ($fichiers as [$photo, $facture]) {
            $this->photos->effacerSiInutilisee($photo);
            $this->factures->effacerSiInutilisee($facture);
        }

        return $bilan;
    }

    /**
     * @param list<StockObjet> $objets
     *
     * @return list<int>
     */
    private static function identifiants(array $objets): array
    {
        return array_map(static fn (StockObjet $o): int => (int) $o->getId(), $objets);
    }

    /**
     * Une liste vide n'est pas acceptée par IN : 0 ne correspond à aucune fiche.
     *
     * @param list<int> $ids
     *
     * @return non-empty-list<int>
     */
    private static function liste(array $ids): array
    {
        return [] === $ids ? [0] : $ids;
    }

    /**
     * @param list<int>            $ids
     * @param array<string, mixed> $parametres
     *
     * @return list<int>
     */
    private function ids(string $dql, array $ids, array $parametres = []): array
    {
        $trouves = $this->entityManager
            ->createQuery($dql)
            ->setParameters(['ids' => self::liste($ids)] + $parametres)
            ->getSingleColumnResult();

        return array_values(array_map(intval(...), $trouves));
    }

    /**
     * @param list<int>            $ids
     * @param array<string, mixed> $parametres
     */
    private function compter(string $dql, array $ids, array $parametres = []): int
    {
        return (int) $this->entityManager
            ->createQuery($dql)
            ->setParameters(['ids' => self::liste($ids)] + $parametres)
            ->getSingleScalarResult();
    }
}
