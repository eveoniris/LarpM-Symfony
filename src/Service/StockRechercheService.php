<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockEmprunt;
use App\Entity\StockLocalisation;
use App\Entity\StockMouvement;
use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\StockTag;
use App\Repository\StockObjetRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Lectures et recherches utilisées par les écrans (aucune modification de données).
 */
final readonly class StockRechercheService
{
    public const PAR_PAGE = 25;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockObjetRepository $objetRepository,
    ) {
    }

    /**
     * Statut affiché, calculé selon les quantités (jamais enregistré) :
     * En stock, Partiellement emprunté, Emprunté ou Hors stock.
     */
    public static function statutAffiche(?string $statut, int $nombre, int $empruntee): string
    {
        if ('Hors stock' === $statut) {
            return 'Hors stock';
        }

        if ($empruntee <= 0) {
            return 'En stock';
        }

        return $empruntee >= $nombre ? 'Emprunté' : 'Partiellement emprunté';
    }

    /**
     * Données chiffrées pour la page d'accueil.
     *
     * @return array<string, int>
     */
    public function statistiques(): array
    {
        $compter = function (string $dql, array $parametres = []): int {
            $requete = $this->entityManager->createQuery($dql);
            foreach ($parametres as $nom => $valeur) {
                $requete->setParameter($nom, $valeur);
            }

            return (int) $requete->getSingleScalarResult();
        };

        return [
            'objets' => $compter('SELECT COUNT(o.id) FROM ' . StockObjet::class . ' o'),
            'horsStock' => $compter('SELECT COUNT(o.id) FROM ' . StockObjet::class . ' o WHERE o.statut = :s', ['s' => 'Hors stock']),
            'localisations' => $compter('SELECT COUNT(l.id) FROM ' . StockLocalisation::class . ' l WHERE l.actif = true'),
            'tags' => $compter('SELECT COUNT(t.id) FROM ' . StockTag::class . ' t WHERE t.actif = true'),
            'empruntsEnCours' => $compter('SELECT COUNT(e.id) FROM ' . StockEmprunt::class . ' e WHERE e.statutDossier = :s', ['s' => 'En cours']),
            'empruntsEnRetard' => $compter('SELECT COUNT(e.id) FROM ' . StockEmprunt::class . ' e WHERE e.statutDossier = :s', ['s' => 'En retard']),
            'empruntsLitige' => $compter('SELECT COUNT(e.id) FROM ' . StockEmprunt::class . ' e WHERE e.statutDossier = :s', ['s' => 'Litige']),
        ];
    }

    /**
     * @return list<StockObjet>
     */
    public function derniersObjets(int $limite = 8): array
    {
        return $this->entityManager
            ->createQuery('SELECT o FROM ' . StockObjet::class . ' o ORDER BY o.id DESC')
            ->setMaxResults($limite)
            ->getResult();
    }

    /**
     * Dossiers à surveiller : en retard ou en litige.
     *
     * @return list<StockEmprunt>
     */
    public function dossiersASurveiller(int $limite = 10): array
    {
        return $this->entityManager
            ->createQuery('SELECT e FROM ' . StockEmprunt::class . ' e WHERE e.statutDossier IN (:s) ORDER BY e.dateRetourPrevue ASC')
            ->setParameter('s', ['En retard', 'Litige'])
            ->setMaxResults($limite)
            ->getResult();
    }

    /**
     * Recherche paginée des objets avec leurs quantités calculées.
     *
     * @param array<string, mixed> $filtres q, localisation, rangement, tag, nature, etat, statut, proprietaire, empruntable
     *
     * @return array{lignes: list<array{objet: StockObjet, empruntee: int, disponible: int, statutAffiche: string}>, total: int, page: int, pages: int}
     */
    public function rechercherObjets(array $filtres, int $page): array
    {
        $qb = $this->entityManager->createQueryBuilder()->select('o')->from(StockObjet::class, 'o');
        $this->appliquerFiltres($qb, $filtres);

        $total = (int) (clone $qb)->select('COUNT(o.id)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $page), $pages);

        /** @var list<StockObjet> $objets */
        $objets = $qb
            ->orderBy('o.numero', 'ASC')
            ->setFirstResult(($page - 1) * self::PAR_PAGE)
            ->setMaxResults(self::PAR_PAGE)
            ->getQuery()
            ->getResult();

        $empruntees = $this->objetRepository->getQuantitesEmpruntees(array_map(static fn (StockObjet $o): int => (int) $o->getId(), $objets));

        $lignes = [];
        foreach ($objets as $objet) {
            $empruntee = $empruntees[(int) $objet->getId()] ?? 0;
            $nombre = (int) $objet->getNombre();

            $lignes[] = [
                'objet' => $objet,
                'empruntee' => $empruntee,
                'disponible' => 'Hors stock' === $objet->getStatut() ? 0 : max(0, $nombre - $empruntee),
                'statutAffiche' => self::statutAffiche($objet->getStatut(), $nombre, $empruntee),
            ];
        }

        return ['lignes' => $lignes, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Quantités d'un objet : empruntée, disponible, statut affiché.
     *
     * @return array{empruntee: int, disponible: int, statutAffiche: string}
     */
    public function quantitesObjet(StockObjet $objet): array
    {
        $empruntee = null === $objet->getId() ? 0 : $this->objetRepository->getQuantiteEmpruntee((int) $objet->getId());
        $nombre = (int) $objet->getNombre();

        return [
            'empruntee' => $empruntee,
            'disponible' => 'Hors stock' === $objet->getStatut() ? 0 : max(0, $nombre - $empruntee),
            'statutAffiche' => self::statutAffiche($objet->getStatut(), $nombre, $empruntee),
        ];
    }

    /**
     * Mouvements d'un objet (en tant qu'origine ou destination), du plus récent au plus ancien.
     *
     * @return list<StockMouvement>
     */
    public function mouvementsObjet(StockObjet $objet): array
    {
        return $this->entityManager
            ->createQuery('SELECT m FROM ' . StockMouvement::class . ' m WHERE m.objetOrigine = :o OR m.objetDestination = :o ORDER BY m.dateMouvement DESC, m.id DESC')
            ->setParameter('o', $objet)
            ->getResult();
    }

    /**
     * Historique paginé des mouvements. Filtre optionnel : texte contenu dans le numéro ou le nom d'un objet.
     *
     * @return array{mouvements: list<StockMouvement>, total: int, page: int, pages: int}
     */
    public function rechercherMouvements(?string $texte, int $page): array
    {
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select('m', 'oo', 'od', 'lo', 'ld')
            ->from(StockMouvement::class, 'm')
            ->join('m.objetOrigine', 'oo')
            ->join('m.objetDestination', 'od')
            ->join('m.localisationOrigine', 'lo')
            ->join('m.localisationDestination', 'ld');

        $texte = null === $texte ? '' : mb_strtolower(trim($texte));
        if ('' !== $texte) {
            $qb->andWhere('LOWER(oo.numero) LIKE :t OR LOWER(oo.nom) LIKE :t OR LOWER(od.numero) LIKE :t OR LOWER(od.nom) LIKE :t')
                ->setParameter('t', '%' . $texte . '%');
        }

        $total = (int) (clone $qb)->select('COUNT(m.id)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $page), $pages);

        /** @var list<StockMouvement> $mouvements */
        $mouvements = $qb
            ->orderBy('m.dateMouvement', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setFirstResult(($page - 1) * self::PAR_PAGE)
            ->setMaxResults(self::PAR_PAGE)
            ->getQuery()
            ->getResult();

        return ['mouvements' => $mouvements, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * @return list<StockMouvement>
     */
    public function derniersMouvements(int $limite = 8): array
    {
        return $this->entityManager
            ->createQuery('SELECT m FROM ' . StockMouvement::class . ' m ORDER BY m.dateMouvement DESC, m.id DESC')
            ->setMaxResults($limite)
            ->getResult();
    }

    /**
     * Dossiers d'emprunt paginés. Filtres : statut, texte (numéro de dossier ou nom de l'emprunteur).
     *
     * @return array{emprunts: list<StockEmprunt>, total: int, page: int, pages: int}
     */
    public function rechercherEmprunts(?string $statut, ?string $texte, int $page): array
    {
        $qb = $this->entityManager->createQueryBuilder()->select('e')->from(StockEmprunt::class, 'e');

        if (null !== $statut && '' !== $statut) {
            $qb->andWhere('e.statutDossier = :statut')->setParameter('statut', $statut);
        }

        $texte = null === $texte ? '' : mb_strtolower(trim($texte));
        if ('' !== $texte) {
            $qb->andWhere('LOWER(e.numeroDossier) LIKE :t OR LOWER(e.nomEmprunteur) LIKE :t')
                ->setParameter('t', '%' . $texte . '%');
        }

        $total = (int) (clone $qb)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $page), $pages);

        /** @var list<StockEmprunt> $emprunts */
        $emprunts = $qb
            ->orderBy('e.dateEmprunt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setFirstResult(($page - 1) * self::PAR_PAGE)
            ->setMaxResults(self::PAR_PAGE)
            ->getQuery()
            ->getResult();

        return ['emprunts' => $emprunts, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Liste unifiée de la logistique : dossiers d'emprunt ET demandes envoyées non encore acceptées
     * (Demandé, Refusé, Annulé). Une demande acceptée n'apparaît qu'une fois, sous forme de dossier.
     * Les demandes à traiter (« Demandé ») sont toujours en tête, puis les lignes les plus récentes.
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function rechercherDossiers(?string $statut, ?string $texte, int $page): array
    {
        $statut = null === $statut ? '' : $statut;
        $statutsDemande = [StockPanier::STATUT_DEMANDE, StockPanier::STATUT_REFUSE, StockPanier::STATUT_ANNULE];
        $texte = null === $texte ? '' : mb_strtolower(trim($texte));
        $lignes = [];

        if ('' === $statut || !in_array($statut, $statutsDemande, true)) {
            $qb = $this->entityManager->createQueryBuilder()->select('e')->from(StockEmprunt::class, 'e');
            if ('' !== $statut) {
                $qb->andWhere('e.statutDossier = :statut')->setParameter('statut', $statut);
            }
            if ('' !== $texte) {
                $qb->andWhere('LOWER(e.numeroDossier) LIKE :t OR LOWER(e.nomEmprunteur) LIKE :t')->setParameter('t', '%' . $texte . '%');
            }
            /** @var list<StockEmprunt> $emprunts */
            $emprunts = $qb->getQuery()->getResult();
            foreach ($emprunts as $e) {
                $localisations = [];
                foreach ($e->getStockEmpruntObjets() as $l) {
                    $loc = $l->getObjet()?->getLocalisation();
                    if (null !== $loc) {
                        $localisations[(int) $loc->getId()] = (string) $loc->getNom();
                    }
                }
                $lignes[] = [
                    'type' => 'dossier',
                    'id' => (int) $e->getId(),
                    'numero' => (string) $e->getNumeroDossier(),
                    'emprunteur' => (string) $e->getNomEmprunteur(),
                    'localisations' => implode(', ', $localisations),
                    'lieu' => (string) $e->getLieuUtilisation(),
                    'retour' => $e->getDateRetourPrevue(),
                    'statut' => (string) $e->getStatutDossier(),
                    'tri' => $e->getDateEmprunt()?->format('Y-m-d') . sprintf('%010d', (int) $e->getId()),
                ];
            }
        }

        if ('' === $statut || in_array($statut, $statutsDemande, true)) {
            $qb = $this->entityManager
                ->createQueryBuilder()
                ->select('p')
                ->from(StockPanier::class, 'p')
                ->andWhere('p.statut IN (:s)')
                ->setParameter('s', '' === $statut ? $statutsDemande : [$statut]);
            if ('' !== $texte) {
                $qb->andWhere('LOWER(p.numeroDemande) LIKE :t OR LOWER(p.nomEmprunteur) LIKE :t')->setParameter('t', '%' . $texte . '%');
            }
            /** @var list<StockPanier> $demandes */
            $demandes = $qb->getQuery()->getResult();
            foreach ($demandes as $d) {
                $localisations = [];
                foreach ($d->getLignes() as $l) {
                    $loc = $l->getObjet()?->getLocalisation();
                    if (null !== $loc) {
                        $localisations[(int) $loc->getId()] = (string) $loc->getNom();
                    }
                }
                $lignes[] = [
                    'type' => 'demande',
                    'id' => (int) $d->getId(),
                    'numero' => (string) $d->getNumeroDemande(),
                    'emprunteur' => (string) $d->getNomEmprunteur(),
                    'localisations' => implode(', ', $localisations),
                    'lieu' => $d->isMemesRaisonEtLieu() ? (string) $d->getLieuUtilisation() : 'Variable : voir le détail de chaque objet',
                    'retour' => $d->getDateRetourPrevue(),
                    'statut' => (string) $d->getStatut(),
                    'tri' => $d->getDateDemande()?->format('Y-m-d') . sprintf('%010d', (int) $d->getId()),
                ];
            }
        }

        usort(
            $lignes,
            static fn (array $a, array $b): int => [StockPanier::STATUT_DEMANDE === $b['statut'], (string) $b['tri']] <=> [StockPanier::STATUT_DEMANDE === $a['statut'], (string) $a['tri']],
        );
        $total = count($lignes);
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $page), $pages);

        return ['lignes' => array_slice($lignes, ($page - 1) * self::PAR_PAGE, self::PAR_PAGE), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Rangements d'une localisation avec le nombre de fiches d'objets qu'ils contiennent.
     *
     * @return array<int, int> [id du rangement => nombre de fiches]
     */
    public function nombreObjetsParRangement(StockLocalisation $localisation): array
    {
        $lignes = $this->entityManager
            ->createQuery('SELECT IDENTITY(o.rangement) AS rid, COUNT(o.id) AS n FROM ' . StockObjet::class . ' o WHERE o.localisation = :l AND o.rangement IS NOT NULL GROUP BY o.rangement')
            ->setParameter('l', $localisation)
            ->getArrayResult();

        $resultat = [];
        foreach ($lignes as $ligne) {
            $resultat[(int) $ligne['rid']] = (int) $ligne['n'];
        }

        return $resultat;
    }

    /**
     * @param array<string, mixed> $f
     */
    private function appliquerFiltres(QueryBuilder $qb, array $f): void
    {
        $texte = isset($f['q']) ? mb_strtolower(trim((string) $f['q'])) : '';
        if ('' !== $texte) {
            $qb->andWhere('LOWER(o.numero) LIKE :q OR LOWER(o.nom) LIKE :q OR LOWER(o.description) LIKE :q')
                ->setParameter('q', '%' . $texte . '%');
        }

        if (!empty($f['localisation'])) {
            $qb->andWhere('o.localisation = :localisation')->setParameter('localisation', $f['localisation']);
        }

        if (!empty($f['rangement'])) {
            $qb->andWhere('o.rangement = :rangement')->setParameter('rangement', $f['rangement']);
        }

        if (!empty($f['tag'])) {
            $qb->andWhere(':tag MEMBER OF o.tags')->setParameter('tag', $f['tag']);
        }

        foreach (['nature', 'etat', 'statut'] as $champ) {
            if (isset($f[$champ]) && '' !== $f[$champ]) {
                $qb->andWhere('o.' . $champ . ' = :' . $champ)->setParameter($champ, $f[$champ]);
            }
        }

        $proprietaire = isset($f['proprietaire']) ? mb_strtolower(trim((string) $f['proprietaire'])) : '';
        if ('' !== $proprietaire) {
            $qb->andWhere('LOWER(o.proprietaire) LIKE :proprietaire')->setParameter('proprietaire', '%' . $proprietaire . '%');
        }
    }
}
