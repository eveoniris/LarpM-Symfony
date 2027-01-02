<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockEmprunt;
use App\Entity\StockLocalisation;
use App\Entity\StockHistorique;
use App\Entity\StockMouvement;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\StockPanier;
use App\Entity\StockTag;
use App\Entity\User;
use App\Repository\StockObjetRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Lectures et recherches utilisées par les écrans (aucune modification de données).
 */
final readonly class StockRechercheService
{
    public const PAR_PAGE = 25;

    /** Nombres de lignes proposés en bas des listes, le premier étant celui par défaut. */
    public const array TAILLES_OBJETS = [self::PAR_PAGE, 75, 150, 300];
    public const array TAILLES_ETIQUETTES = [75, 150, 300];

    public const string TRANSFERT = 'Transfert';

    /** Types de lignes du journal des mouvements. */
    public const array TYPES_MOUVEMENTS = [self::TRANSFERT, StockHistorique::CREATION, StockHistorique::MODIFICATION];

    /** Transferts, traces des fiches, et création des objets plus anciens que ces traces. */
    private const string JOURNAL =
        "SELECT 'Transfert' AS type, m.id AS id, m.date_mouvement AS moment, m.responsable_id AS auteur, m.objet_origine_id AS objet, m.objet_destination_id AS destination FROM stock_mouvement m"
            . ' UNION ALL SELECT h.action, h.id, h.date, h.utilisateur_id, h.objet_id, h.objet_id FROM stock_historique h'
            . " UNION ALL SELECT 'Création', NULL, o.creation_date, NULL, o.id, o.id FROM stock_objet o WHERE NOT EXISTS (SELECT 1 FROM stock_historique c WHERE c.objet_id = o.id AND c.action = 'Création')";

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
     * @return array{lignes: list<array{objet: StockObjet, empruntee: int, disponible: int, demandee: int, statutAffiche: string}>, total: int, page: int, pages: int, parPage: int}
     */
    public function rechercherObjets(array $filtres, int $page, int $parPage = self::PAR_PAGE): array
    {
        $qb = $this->entityManager->createQueryBuilder()->select('o')->from(StockObjet::class, 'o');
        $this->appliquerFiltres($qb, $filtres);

        $total = (int) (clone $qb)->select('COUNT(o.id)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);

        /** @var list<StockObjet> $objets */
        $objets = $qb
            ->orderBy('o.numero', 'ASC')
            ->setFirstResult(($page - 1) * $parPage)
            ->setMaxResults($parPage)
            ->getQuery()
            ->getResult();

        $ids = array_map(static fn (StockObjet $o): int => (int) $o->getId(), $objets);
        // Étiquettes et emplacements de toute la page en une seule requête, au lieu d'une par objet
        $this->entityManager
            ->createQuery('SELECT o, t, l, r FROM ' . StockObjet::class . ' o LEFT JOIN o.tags t LEFT JOIN o.localisation l LEFT JOIN o.rangement r WHERE o.id IN (:ids)')
            ->setParameter('ids', [] === $ids ? [0] : $ids)
            ->getResult();
        $empruntees = $this->objetRepository->getQuantitesEmpruntees($ids);
        $demandees = $this->objetRepository->getQuantitesDemandees($ids);

        $lignes = [];
        foreach ($objets as $objet) {
            $empruntee = $empruntees[(int) $objet->getId()] ?? 0;
            $nombre = (int) $objet->getNombre();

            $lignes[] = [
                'objet' => $objet,
                'empruntee' => $empruntee,
                'disponible' => 'Hors stock' === $objet->getStatut() ? 0 : max(0, $nombre - $empruntee),
                'demandee' => $demandees[(int) $objet->getId()] ?? 0,
                'statutAffiche' => self::statutAffiche($objet->getStatut(), $nombre, $empruntee),
            ];
        }

        return ['lignes' => $lignes, 'total' => $total, 'page' => $page, 'pages' => $pages, 'parPage' => $parPage];
    }

    /**
     * Quantités d'un objet : empruntée, disponible, demandée (en attente de la logistique), statut affiché.
     *
     * @return array{empruntee: int, disponible: int, demandee: int, statutAffiche: string}
     */
    public function quantitesObjet(StockObjet $objet): array
    {
        $empruntee = null === $objet->getId() ? 0 : $this->objetRepository->getQuantiteEmpruntee((int) $objet->getId());
        $nombre = (int) $objet->getNombre();

        return [
            'empruntee' => $empruntee,
            'disponible' => 'Hors stock' === $objet->getStatut() ? 0 : max(0, $nombre - $empruntee),
            'demandee' => $this->objetRepository->getQuantitesDemandees([(int) $objet->getId()])[(int) $objet->getId()] ?? 0,
            'statutAffiche' => self::statutAffiche($objet->getStatut(), $nombre, $empruntee),
        ];
    }

    /**
     * Historique d'un objet, du plus récent au plus ancien : création, modifications et transferts.
     * Les objets créés avant cette trace n'ont que leur date de création, sans auteur.
     *
     * @return list<array{date: \DateTimeImmutable, heure: bool, action: string, utilisateur: string, mouvement: StockMouvement|null}>
     */
    public function historiqueObjet(StockObjet $objet): array
    {
        /** @var list<StockHistorique> $traces */
        $traces = $this->entityManager
            ->createQuery('SELECT h FROM ' . StockHistorique::class . ' h WHERE h.objet = :o ORDER BY h.date DESC, h.id DESC')
            ->setParameter('o', $objet)
            ->getResult();

        $lignes = [];
        foreach ($this->mouvementsObjet($objet) as $mouvement) {
            $lignes[] = [
                'date' => $mouvement->getDateMouvement(),
                'heure' => true,
                'action' => self::TRANSFERT,
                'utilisateur' => StockPersonneService::nom($mouvement->getResponsable()),
                'mouvement' => $mouvement,
            ];
        }

        $creation = null;
        foreach ($traces as $trace) {
            $ligne = ['date' => $trace->getDate(), 'heure' => true, 'action' => $trace->getAction(), 'utilisateur' => StockPersonneService::nom($trace->getUtilisateur()), 'mouvement' => null];
            if (StockHistorique::CREATION === $trace->getAction()) {
                $creation = $ligne;
            } else {
                $lignes[] = $ligne;
            }
        }

        usort($lignes, static fn (array $a, array $b): int => $b['date'] <=> $a['date']);

        $dateCreation = $objet->getCreationDate();
        if (null === $creation && null !== $dateCreation) {
            $creation = ['date' => $dateCreation, 'heure' => false, 'action' => StockHistorique::CREATION, 'utilisateur' => '—', 'mouvement' => null];
        }

        // La création est toujours la première ligne de la vie de l'objet, donc la dernière affichée.
        return null === $creation ? $lignes : [...$lignes, $creation];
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
     * Journal paginé de tous les objets : transferts, créations et modifications, du plus récent au plus ancien.
     *
     * @param array<string, mixed> $filtres q (numéro ou nom d'objet), type, responsable (User), du, au (dates, jours compris)
     *
     * @return array{lignes: list<array{date: \DateTimeImmutable, heure: bool, action: string, utilisateur: string, mouvement: StockMouvement|null, objet: StockObjet}>, total: int, page: int, pages: int}
     */
    public function rechercherMouvements(array $filtres, int $page): array
    {
        $conditions = ['1 = 1'];
        $parametres = [];
        $texte = trim((string) ($filtres['q'] ?? ''));
        if ('' !== $texte) {
            $conditions[] = '(o1.numero LIKE :texte OR o1.nom LIKE :texte OR o2.numero LIKE :texte OR o2.nom LIKE :texte)';
            $parametres['texte'] = '%' . addcslashes($texte, '%_\\') . '%';
        }
        if (!empty($filtres['type'])) {
            $conditions[] = 'j.type = :type';
            $parametres['type'] = $filtres['type'];
        }
        if (($filtres['responsable'] ?? null) instanceof User) {
            $conditions[] = 'j.auteur = :auteur';
            $parametres['auteur'] = $filtres['responsable']->getId();
        }
        if (($filtres['du'] ?? null) instanceof \DateTimeImmutable) {
            $conditions[] = 'j.moment >= :du';
            $parametres['du'] = $filtres['du']->format('Y-m-d');
        }
        if (($filtres['au'] ?? null) instanceof \DateTimeImmutable) {
            $conditions[] = 'j.moment < :apres';
            $parametres['apres'] = $filtres['au']->modify('+1 day')->format('Y-m-d');
        }

        $source = ' FROM (' . self::JOURNAL . ') j JOIN stock_objet o1 ON o1.id = j.objet JOIN stock_objet o2 ON o2.id = j.destination WHERE ' . implode(' AND ', $conditions);
        $connexion = $this->entityManager->getConnection();
        $total = (int) $connexion->fetchOne('SELECT COUNT(*)' . $source, $parametres);
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $page), $pages);

        // À la même seconde (transfert partiel), la création passe avant le transfert dans le temps.
        $references = $connexion->fetchAllAssociative(
            'SELECT j.type, j.id, j.objet' . $source . sprintf(" ORDER BY j.moment DESC, j.type = 'Création', j.id DESC LIMIT %d OFFSET %d", self::PAR_PAGE, ($page - 1) * self::PAR_PAGE),
            $parametres,
        );

        return ['lignes' => $this->lignesJournal($references), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * @param list<array<string, mixed>> $references type, id (vide : création sans auteur connu) et objet
     *
     * @return list<array{date: \DateTimeImmutable, heure: bool, action: string, utilisateur: string, mouvement: StockMouvement|null, objet: StockObjet}>
     */
    private function lignesJournal(array $references): array
    {
        // Chargement groupé des objets de la page.
        $this->objetRepository->findBy(['id' => array_column($references, 'objet')]);

        $lignes = [];
        foreach ($references as $reference) {
            $objet = $this->objetRepository->find((int) $reference['objet']);
            if (null === $objet) {
                continue;
            }

            $transfert = self::TRANSFERT === $reference['type'];
            $mouvement = $transfert ? $this->entityManager->find(StockMouvement::class, (int) $reference['id']) : null;
            $trace = $transfert || null === $reference['id'] ? null : $this->entityManager->find(StockHistorique::class, (int) $reference['id']);
            $date = $mouvement?->getDateMouvement() ?? $trace?->getDate();
            $lignes[] = [
                'date' => $date ?? $objet->getCreationDate() ?? new \DateTimeImmutable(),
                'heure' => null !== $date,
                'action' => (string) $reference['type'],
                'utilisateur' => StockPersonneService::nom($mouvement?->getResponsable() ?? $trace?->getUtilisateur()),
                'mouvement' => $mouvement,
                'objet' => $objet,
            ];
        }

        return $lignes;
    }

    /**
     * Personnes présentes dans le journal des mouvements, par nom.
     *
     * @return list<User>
     */
    public function responsablesMouvements(): array
    {
        /** @var list<User> $personnes */
        $personnes = $this->entityManager
            ->createQuery(
                'SELECT u, e FROM '
                . User::class
                . ' u LEFT JOIN u.etatCivil e WHERE u.id IN (SELECT IDENTITY(m.responsable) FROM '
                . StockMouvement::class
                . ' m WHERE m.responsable IS NOT NULL) OR u.id IN (SELECT IDENTITY(h.utilisateur) FROM '
                . StockHistorique::class
                . ' h WHERE h.utilisateur IS NOT NULL)',
            )
            ->getResult();
        usort($personnes, static fn (User $a, User $b): int => strcasecmp(StockPersonneService::nom($a), StockPersonneService::nom($b)));

        return $personnes;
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
            $rangement = $f['rangement'];
            $qb->setParameter('rangement', $rangement);
            if ($rangement instanceof StockRangement && $rangement->estHorsRangement()) {
                // Les objets enregistrés sans rangement sont, eux aussi, hors rangement.
                $qb->andWhere('o.rangement = :rangement OR (o.rangement IS NULL AND o.localisation = :localisationRangement)')->setParameter('localisationRangement', $rangement->getLocalisation());
            } else {
                $qb->andWhere('o.rangement = :rangement');
            }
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
