<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Genre;
use App\Entity\Gn;
use App\Entity\GroupeGn;
use App\Entity\Langue;
use App\Entity\Participant;
use App\Entity\StatistiqueArchive;
use App\Enum\CompetenceFamilyType;
use App\Repository\ClasseRepository;
use App\Repository\CompetenceRepository;
use App\Repository\GroupeGnRepository;
use App\Repository\StatistiqueArchiveRepository;
use App\Service\Statistique\Population;
use App\Service\Statistique\Tableau;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Chiffres du tableau de bord /statistique, calculés à partir des participants des GN.
 *
 * La population comptée suit la règle commune Statistique\Population.
 * Quand un GN est archivé, ses chiffres clés et ses répartitions sont lus dans l'archive sans être recalculés.
 */
readonly class StatistiqueDashboardService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClasseRepository $classeRepository,
        private CompetenceRepository $competenceRepository,
        private GroupeGnRepository $groupeGnRepository,
        private StatistiqueArchiveRepository $archiveRepository,
    ) {
    }

    /**
     * Fige les chiffres actuels du GN, en remplaçant l'archive précédente.
     */
    public function figer(Gn $gn): StatistiqueArchive
    {
        $archive = $this->archiveRepository->findOneByGn($gn) ?? new StatistiqueArchive($gn);
        $archive->figer(['kpis' => $this->calculerKpis($gn), 'repartitions' => $this->calculerRepartitions($gn)]);

        $this->entityManager->persist($archive);
        $this->entityManager->flush();

        return $archive;
    }

    /**
     * @param list<Gn> $gns
     *
     * @return array<int, StatistiqueArchive> indexées par identifiant de GN
     */
    public function getArchives(array $gns): array
    {
        $archives = [];
        foreach ($gns as $gn) {
            $archive = $this->archiveRepository->findOneByGn($gn);
            if (null !== $archive) {
                $archives[(int) $gn->getId()] = $archive;
            }
        }

        return $archives;
    }

    /**
     * Chiffres clés du GN : ceux de l'archive s'il y en a une, sinon calculés à la demande.
     *
     * @return array{
     *     participants: int, joueurs: int, personnages: int, etatCivil: int, sansGroupe: int,
     *     placesTotal: int, placesPrises: int, placesLibres: int,
     *     tauxPersonnages: float, tauxEtatCivil: float, tauxPlaces: float,
     *     pnj: int, morts: int, pjEtPnj: int
     * }
     */
    public function getKpis(Gn $gn): array
    {
        return $this->archiveRepository->findOneByGn($gn)?->getDonnees()['kpis'] ?? $this->calculerKpis($gn);
    }

    /**
     * @return array{
     *     participants: int, joueurs: int, personnages: int, etatCivil: int, sansGroupe: int,
     *     placesTotal: int, placesPrises: int, placesLibres: int,
     *     tauxPersonnages: float, tauxEtatCivil: float, tauxPlaces: float,
     *     pnj: int, morts: int, pjEtPnj: int
     * }
     */
    private function calculerKpis(Gn $gn): array
    {
        $participants = $this->countParticipants($gn, 'COUNT(part.id)');
        $joueurs = $this->countParticipants($gn, 'COUNT(DISTINCT part.user)');
        $personnages = $this->countPersonnages($gn);
        $etatCivil = $this->countParticipants($gn, 'COUNT(DISTINCT part.user)', 'u.etatCivil IS NOT NULL');
        $sansGroupe = $this->countParticipants($gn, 'COUNT(part.id)', 'part.groupeGn IS NULL');

        $placesTotal = 0;
        $placesPrises = 0;
        foreach ($this->getGroupesGnJoueurs($gn) as $groupeGn) {
            $placesTotal += $groupeGn->getPlaceTotal();
            $placesPrises += $groupeGn->getNombreMembres();
        }

        return [
            'participants' => $participants,
            'joueurs' => $joueurs,
            'personnages' => $personnages,
            'etatCivil' => $etatCivil,
            'sansGroupe' => $sansGroupe,
            'placesTotal' => $placesTotal,
            'placesPrises' => $placesPrises,
            'placesLibres' => $placesTotal - $placesPrises,
            'tauxPersonnages' => $this->pourcentage($personnages, $placesTotal),
            'tauxEtatCivil' => $this->pourcentage($etatCivil, $joueurs),
            'tauxPlaces' => $this->pourcentage($placesPrises, $placesTotal),
            'pnj' => $this->countParticipants($gn, 'COUNT(part.id)', 'b.id IS NOT NULL AND ' . \sprintf(Population::SQL_PNJ, 'b')),
            'morts' => $this->countParticipants($gn, 'COUNT(DISTINCT pe.id)', 'pe.vivant = false', 'pe'),
            'pjEtPnj' => $this->countPjEtPnj($gn),
        ];
    }

    /**
     * Chiffres clés comparés d'un GN à l'autre.
     *
     * @param non-empty-list<Gn> $gns
     */
    public function tableauChiffres(array $gns): Tableau
    {
        $indicateurs = [
            'joueurs' => 'Joueurs inscrits',
            'personnages' => 'Personnages PJ vivants',
            'etatCivil' => 'État civil rempli',
            'placesTotal' => 'Places des groupes PJ',
            'placesPrises' => 'Places prises',
            'placesLibres' => 'Places libres',
            'sansGroupe' => 'Sans groupe',
            'pnj' => 'PNJ',
            'morts' => 'Personnages morts',
            'pjEtPnj' => 'Personnages ayant été PJ et PNJ',
        ];
        /** @var list<array<string, int|float>> $kpis une archive peut ne pas avoir toutes les clés */
        $kpis = array_map($this->getKpis(...), $gns);

        $lignes = [];
        foreach ($indicateurs as $cle => $libelle) {
            // Une archive antérieure à l'ajout d'un indicateur ne le contient pas
            $lignes[] = [$libelle, ...array_map(static fn (array $chiffres): int|float|string => $chiffres[$cle] ?? '-', $kpis)];
        }

        return new Tableau('Chiffres clés', ['Indicateur', ...$this->libelles($gns)], $lignes);
    }

    /**
     * Répartitions comparées d'un GN à l'autre, indexées par l'identifiant de leur export CSV.
     *
     * @param non-empty-list<Gn> $gns
     *
     * @return array<string, Tableau>
     */
    public function tableauxRepartitions(array $gns): array
    {
        $titres = [
            'langues' => ['Territoires des groupes inscrits par langue', 'Langue'],
            'classes' => ['Personnages par classe', 'Classe'],
            'genres' => ['Personnages par genre', 'Genre'],
            'competencesFamily' => ['Personnages par famille de compétences', 'Famille'],
            'competences' => ['Compétences par famille et niveau', 'Compétence'],
            'constructions' => ['Constructions par territoire', 'Territoire'],
        ];
        /** @var list<array<string, list<array{label: string, value: int}>>> $repartitions idem */
        $repartitions = array_map($this->getRepartitions(...), $gns);
        $colonnes = $this->libelles($gns);

        $tableaux = [];
        foreach ($titres as $cle => [$titre, $premiereColonne]) {
            $series = array_map(static fn (array $repartition): array => $repartition[$cle] ?? [], $repartitions);
            $tableaux[$cle] = Tableau::comparaison($titre, $premiereColonne, $colonnes, $series);
        }

        return $tableaux;
    }

    /**
     * Jeux de données des graphiques : chaque entrée est une liste de ['label' => string, 'value' => int].
     *
     * @return array{langues: list<array{label: string, value: int}>, classes: list<array{label: string, value: int}>, genres: list<array{label: string, value: int}>, competences: list<array{label: string, value: int}>, competencesFamily: list<array{label: string, value: int}>, constructions: list<array{label: string, value: int}>}
     */
    public function getRepartitions(Gn $gn): array
    {
        return $this->archiveRepository->findOneByGn($gn)?->getDonnees()['repartitions'] ?? $this->calculerRepartitions($gn);
    }

    /**
     * @return array{langues: list<array{label: string, value: int}>, classes: list<array{label: string, value: int}>, genres: list<array{label: string, value: int}>, competences: list<array{label: string, value: int}>, competencesFamily: list<array{label: string, value: int}>, constructions: list<array{label: string, value: int}>}
     */
    private function calculerRepartitions(Gn $gn): array
    {
        $em = $this->entityManager;

        $langues = $em
            ->createQueryBuilder()
            ->select('l.label', 'COUNT(DISTINCT t.id) AS value')
            ->from(Langue::class, 'l')
            ->innerJoin('l.territoires', 't')
            ->innerJoin('t.groupe', 'g')
            ->innerJoin('g.groupeGns', 'ggn')
            ->where('ggn.gn = :gn')
            ->groupBy('l.id', 'l.label')
            ->orderBy('l.label')
            ->setParameter('gn', $gn)
            ->getQuery()
            ->getArrayResult();

        $classes = Population::personnages(
            $this->classeRepository
                ->getQueryBuilderFindAllOrderedByLabel()
                ->select('c.label_masculin AS label', 'COUNT(DISTINCT p.id) AS value')
                ->leftJoin('c.personnages', 'p')
                ->innerJoin('p.participants', 'part')
                ->where('part.gn = :gn')
                ->groupBy('c.id', 'c.label_masculin')
                ->setParameter('gn', $gn),
        )
            ->getQuery()
            ->getArrayResult();

        $competences = Population::personnages(
            $this->competenceRepository
                ->getQueryBuilderFindAllOrderedByLabel()
                ->select('cf.label AS family_label', 'l.label AS level_label', 'COUNT(DISTINCT p.id) AS value')
                ->leftJoin('c.personnages', 'p')
                ->innerJoin('p.participants', 'part')
                ->where('part.gn = :gn')
                ->groupBy('c.id', 'cf.label', 'l.index', 'l.label')
                ->setParameter('gn', $gn),
        )
            ->getQuery()
            ->getArrayResult();

        // Un personnage compte une fois par famille, quel que soit son nombre de compétences (C4)
        /** @var list<array{label: string, value: int|string}> $competencesFamily */
        $competencesFamily = Population::personnages(
            $this->competenceRepository
                ->getQueryBuilderFindAllOrderedByLabel()
                ->select('cf.label AS label', 'COUNT(DISTINCT p.id) AS value')
                ->leftJoin('c.personnages', 'p')
                ->innerJoin('p.participants', 'part')
                // andWhere : where() effacerait le filtre des compétences secrètes de la requête de base
                ->andWhere('part.gn = :gn')
                ->andWhere('cf.id >= 0')
                ->groupBy('cf.id', 'cf.label')
                ->orderBy('cf.label')
                ->setParameter('gn', $gn),
        )
            ->getQuery()
            ->getArrayResult();
        // La pseudo-famille secrète n'est pas affichée
        $competencesFamily = array_values(array_filter(
            $competencesFamily,
            static fn (array $row): bool => CompetenceFamilyType::SECRET !== CompetenceFamilyType::getFromLabel((string) $row['label']),
        ));

        $genres = Population::personnages(
            $em
                ->createQueryBuilder()
                ->select('g.label', 'COUNT(DISTINCT p.id) AS value')
                ->from(Genre::class, 'g')
                ->leftJoin('g.personnages', 'p')
                ->innerJoin('p.participants', 'part')
                ->where('part.gn = :gn')
                ->groupBy('g.id', 'g.label')
                ->orderBy('g.label')
                ->setParameter('gn', $gn),
        )
            ->getQuery()
            ->getArrayResult();

        $constructions = $em
            ->createQueryBuilder()
            ->select('t.nom AS label', 'COUNT(DISTINCT con.id) AS value')
            ->from('App\\Entity\\Territoire', 't')
            ->leftJoin('t.constructions', 'con')
            ->innerJoin('t.groupe', 'g')
            ->innerJoin('g.groupeGns', 'ggn')
            ->where('ggn.gn = :gn')
            ->groupBy('t.id', 't.nom')
            ->orderBy('t.nom')
            ->setParameter('gn', $gn)
            ->getQuery()
            ->getArrayResult();

        $parNiveau = [];
        foreach ($competences as $row) {
            $parNiveau[] = ['label' => $row['family_label'] . ' - ' . $row['level_label'], 'value' => (int) $row['value']];
        }

        return [
            'langues' => $this->toSeries($langues),
            'classes' => $this->toSeries($classes),
            'genres' => $this->toSeries($genres),
            'competences' => $parNiveau,
            'competencesFamily' => $this->toSeries($competencesFamily),
            'constructions' => $this->toSeries($constructions),
        ];
    }

    /**
     * Groupes PJ du GN (les groupes PNJ sont exclus), avec leurs fiefs et participants chargés d'un coup.
     *
     * @return list<GroupeGn>
     */
    private function getGroupesGnJoueurs(Gn $gn): array
    {
        return $this->groupeGnRepository
            ->createQueryBuilder('gg')
            ->innerJoin('gg.groupe', 'g')
            ->addSelect('g')
            ->leftJoin('g.territoires', 't')
            ->addSelect('t')
            ->leftJoin('gg.participants', 'p')
            ->addSelect('p')
            ->leftJoin('p.billet', 'b')
            ->addSelect('b')
            ->where('gg.gn = :gn')
            ->andWhere('g.pj = true OR g.pj IS NULL')
            ->setParameter('gn', $gn)
            ->getQuery()
            ->getResult();
    }

    /**
     * Personnages PJ vivants inscrits au GN.
     */
    private function countPersonnages(Gn $gn): int
    {
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select('COUNT(DISTINCT pe.id)')
            ->from(Participant::class, 'part')
            ->innerJoin('part.user', 'u')
            ->innerJoin('part.personnage', 'pe')
            ->where('part.gn = :gn')
            ->setParameter('gn', $gn);

        return (int) Population::personnages($qb, personnage: 'pe')->getQuery()->getSingleScalarResult();
    }

    /**
     * Personnages inscrits au GN qui ont, tous GN confondus, une participation PNJ et une participation PJ.
     */
    private function countPjEtPnj(Gn $gn): int
    {
        $pnj =
            'EXISTS (SELECT pn.id FROM '
            . Participant::class
            . ' pn INNER JOIN pn.billet bn'
            . ' WHERE pn.personnage = pe AND bn.compteDansPlaces = true AND '
            . \sprintf(Population::SQL_PNJ, 'bn')
            . ')';
        $pj =
            'EXISTS (SELECT pp.id FROM '
            . Participant::class
            . ' pp LEFT JOIN pp.billet bj'
            . ' WHERE pp.personnage = pe AND (bj.id IS NULL OR (bj.compteDansPlaces = true AND NOT ('
            . \sprintf(Population::SQL_PNJ, 'bj')
            . '))))';

        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select('COUNT(DISTINCT pe.id)')
            ->from(Participant::class, 'part')
            ->innerJoin('part.personnage', 'pe')
            ->where('part.gn = :gn')
            ->setParameter('gn', $gn);

        return (int) Population::participants($qb)
            ->andWhere($pnj)
            ->andWhere($pj)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Compte sur les participants du GN qui comptent dans les places (aides de camp exclus).
     */
    private function countParticipants(Gn $gn, string $select, ?string $condition = null, ?string $personnage = null): int
    {
        /** @var QueryBuilder $qb */
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select($select)
            ->from(Participant::class, 'part')
            ->innerJoin('part.user', 'u')
            ->leftJoin('part.billet', 'b')
            ->where('part.gn = :gn')
            ->andWhere('b.id IS NULL OR b.compteDansPlaces = true')
            ->setParameter('gn', $gn);

        if (null !== $personnage) {
            $qb->innerJoin('part.personnage', $personnage);
        }

        if (null !== $condition) {
            $qb->andWhere($condition);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * En-têtes de colonnes : un GN archivé est signalé, à l'écran comme dans les exports.
     *
     * @param list<Gn> $gns
     *
     * @return list<string>
     */
    private function libelles(array $gns): array
    {
        $archives = $this->getArchives($gns);

        return array_map(static function (Gn $gn) use ($archives): string {
            $archive = $archives[(int) $gn->getId()] ?? null;
            if (null === $archive) {
                return (string) $gn->getLabel();
            }

            return \sprintf('%s (figé le %s%s)', $gn->getLabel(), $archive->getFigeLe()->format('d/m/Y'), $archive->isApproximative() ? ', approximatif' : '');
        }, $gns);
    }

    private function pourcentage(int $valeur, int $total): float
    {
        return $total > 0 ? min(100.0, round(($valeur * 100) / $total, precision: 1)) : 0.0;
    }

    /**
     * @param list<array{label: string, value: int|string}> $rows
     *
     * @return list<array{label: string, value: int}>
     */
    private function toSeries(array $rows): array
    {
        return array_map(static fn (array $row): array => ['label' => (string) $row['label'], 'value' => (int) $row['value']], $rows);
    }
}
