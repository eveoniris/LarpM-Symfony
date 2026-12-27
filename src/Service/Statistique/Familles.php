<?php

declare(strict_types=1);

namespace App\Service\Statistique;

use App\Entity\CompetenceFamily;
use App\Entity\Gn;
use App\Entity\GroupeGn;
use App\Entity\Level;
use App\Entity\Participant;
use App\Enum\CompetenceFamilyType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;

/**
 * Indicateurs F1 à F4 (issue 272), zone Jeu et scénario.
 *
 * Un personnage compte une seule fois par famille de compétences, à son niveau le plus élevé.
 * Les groupes analysés sont les groupes PJ du GN, avec les personnages inscrits dans le groupe.
 * Les classements (familles les plus rares) portent sur le premier GN choisi.
 */
final readonly class Familles implements TableauxStatistiques
{
    /** Indice de niveau à partir duquel un personnage est de « haut niveau » (3 : Expert). */
    public const int HAUT_NIVEAU = 3;

    /** Nombre de familles retenues pour chacun des deux signaux de rareté (D5). */
    public const int NOMBRE_RARES = 5;

    private const array FAMILLES_ARMES = [
        CompetenceFamilyType::ONE_HANDED_WEAPON,
        CompetenceFamilyType::TWO_HANDED_WEAPON,
        CompetenceFamilyType::POLEARMS,
        CompetenceFamilyType::RANGED_WEAPONS,
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function tableaux(array $gns): array
    {
        $familles = $this->familles();
        $niveaux = $this->niveaux();
        $inscrits = array_map($this->inscrits(...), $gns);
        $groupes = array_map($this->groupes(...), $gns);
        $colonnes = array_map(static fn (Gn $gn): string => (string) $gn->getLabel(), $gns);

        $parFamille = [];
        $parNiveau = [];
        $experts = [];
        $groupesAvec = [];
        foreach ($gns as $i => $gn) {
            $total = array_fill_keys(array_keys($familles), 0);
            $hauts = $total;
            $detail = [];
            $presence = array_fill_keys(array_keys($familles), []);
            $parFamille[$i] = [];
            $parNiveau[$i] = [];
            foreach ($inscrits[$i] as $personnage) {
                foreach ($personnage['familles'] as $famille => $niveau) {
                    if (!isset($familles[$famille])) {
                        continue;
                    }

                    ++$total[$famille];
                    $hauts[$famille] += $niveau >= self::HAUT_NIVEAU ? 1 : 0;
                    $detail[$famille][$niveau] = ($detail[$famille][$niveau] ?? 0) + 1;
                    foreach ($personnage['groupes'] as $groupe) {
                        if (isset($groupes[$i][$groupe])) {
                            $presence[$famille][$groupe] = true;
                        }
                    }
                }
            }

            foreach ($familles as $id => $famille) {
                $parFamille[$i][] = ['label' => $famille['label'], 'value' => $total[$id]];
                // Les niveaux de chaque famille sont donnés par les compétences, même quand personne ne les a
                foreach ($famille['niveaux'] as $niveau) {
                    $parNiveau[$i][] = [
                        'label' => $famille['label'] . ' - ' . ($niveaux[$niveau] ?? $niveau),
                        'value' => $detail[$id][$niveau] ?? 0,
                    ];
                }
            }

            $experts[$i] = $hauts;
            $groupesAvec[$i] = array_map(\count(...), $presence);
        }

        $totaux = array_map(static fn (array $serie): array => array_combine(array_keys($familles), array_column($serie, 'value')), $parFamille);
        $avecHautNiveau = array_filter($familles, static fn (array $famille): bool => [] !== $famille['niveaux'] && max($famille['niveaux']) >= self::HAUT_NIVEAU);

        [$effectifs, $alertes] = $this->composition($gns, $groupes, $inscrits, $familles);
        [$genres, $ages] = $this->classes($inscrits);

        return [
            'familles' => Tableau::comparaison('Personnages par famille de compétences', 'Famille', $colonnes, array_values($parFamille)),
            'niveaux' => Tableau::comparaison('Personnages par famille et niveau maximal', 'Famille et niveau', $colonnes, array_values($parNiveau)),
            'raresPersonnages' => $this->classement(\sprintf('Les %d familles les moins choisies (personnages)', self::NOMBRE_RARES), $familles, array_values($totaux), $colonnes, self::NOMBRE_RARES),
            'raresGroupes' => $this->classement(
                \sprintf('Les %d familles présentes dans le moins de groupes', self::NOMBRE_RARES),
                $familles,
                array_values($groupesAvec),
                $colonnes,
                self::NOMBRE_RARES,
            ),
            'hautNiveau' => $this->classement(
                'Personnages de niveau ' . ($niveaux[self::HAUT_NIVEAU] ?? self::HAUT_NIVEAU) . ' ou plus par famille',
                $avecHautNiveau,
                array_values($experts),
                $colonnes,
            ),
            'alertes' => new Tableau('Groupes sans soigneur ou sans combattant', ['GN', 'Groupe', 'Personnages', 'Manque'], $alertes),
            'groupes' => new Tableau('Soigneurs et combattants par groupe', ['GN', 'Groupe', 'Personnages', 'Guérison', 'Armes'], $effectifs),
            'classesGenres' => Tableau::comparaison('Classes par genre', 'Classe et genre', $colonnes, $genres),
            'classesAges' => Tableau::comparaison("Classes par tranche d'âge", 'Classe et âge', $colonnes, $ages),
        ];
    }

    /**
     * Familles qui ont au moins une compétence, hors pseudo-famille secrète, triées par nom.
     *
     * @return array<int, array{label: string, type: ?CompetenceFamilyType, niveaux: list<int>}>
     */
    private function familles(): array
    {
        $lignes = $this->entityManager
            ->createQueryBuilder()
            ->select('cf.id', 'cf.label', 'l.index AS niveau')
            ->from(CompetenceFamily::class, 'cf')
            ->innerJoin('cf.competences', 'c')
            ->where('c.secret = 0 OR c.secret IS NULL')
            ->leftJoin('c.level', 'l')
            ->groupBy('cf.id', 'cf.label', 'l.index')
            ->orderBy('cf.label')
            ->addOrderBy('l.index')
            ->getQuery()
            ->getArrayResult();

        $familles = [];
        foreach ($lignes as ['id' => $id, 'label' => $label, 'niveau' => $niveau]) {
            $type = CompetenceFamilyType::getFromLabel((string) $label);
            if ($id < 0 || CompetenceFamilyType::SECRET === $type) {
                continue;
            }

            $familles[$id] ??= ['label' => (string) $label, 'type' => $type, 'niveaux' => []];
            if (null !== $niveau) {
                $familles[$id]['niveaux'][] = (int) $niveau;
            }
        }

        return $familles;
    }

    /**
     * @return array<int, string> nom de chaque niveau, indexé par son indice
     */
    private function niveaux(): array
    {
        $lignes = $this->entityManager
            ->createQueryBuilder()
            ->select('l.index', 'l.label')
            ->from(Level::class, 'l')
            ->getQuery()
            ->getArrayResult();

        return array_column($lignes, 'label', 'index');
    }

    /**
     * Personnages comptés au GN : leur profil, leurs groupes et leur niveau maximal par famille.
     *
     * @return array<int, array{classe: string, genre: string, age: string, groupes: list<int>, familles: array<int, int>}>
     */
    private function inscrits(Gn $gn): array
    {
        $lignes = $this
            ->population($gn)
            ->select('p.id', 'cl.label_masculin AS classe', 'ge.label AS genre', 'a.label AS age', 'IDENTITY(gg.groupe) AS groupe', 'cf.id AS famille', 'MAX(l.index) AS niveau')
            ->leftJoin('p.classe', 'cl')
            ->leftJoin('p.genre', 'ge')
            ->leftJoin('p.age', 'a')
            ->leftJoin('part.groupeGn', 'gg')
            ->leftJoin('p.competences', 'c', Join::WITH, 'c.secret = 0 OR c.secret IS NULL')
            ->leftJoin('c.competenceFamily', 'cf')
            ->leftJoin('c.level', 'l')
            ->groupBy('p.id', 'cl.label_masculin', 'ge.label', 'a.label', 'gg.groupe', 'cf.id')
            ->getQuery()
            ->getArrayResult();

        $inscrits = [];
        foreach ($lignes as $ligne) {
            $id = (int) $ligne['id'];
            $inscrits[$id] ??= [
                'classe' => (string) ($ligne['classe'] ?? 'Non renseignée'),
                'genre' => (string) ($ligne['genre'] ?? 'Non renseigné'),
                'age' => (string) ($ligne['age'] ?? 'Non renseigné'),
                'groupes' => [],
                'familles' => [],
            ];
            if (null !== $ligne['groupe'] && !\in_array((int) $ligne['groupe'], $inscrits[$id]['groupes'], true)) {
                $inscrits[$id]['groupes'][] = (int) $ligne['groupe'];
            }

            if (null !== $ligne['famille']) {
                $inscrits[$id]['familles'][(int) $ligne['famille']] = (int) $ligne['niveau'];
            }
        }

        return $inscrits;
    }

    private function population(Gn $gn): QueryBuilder
    {
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->from(Participant::class, 'part')
            ->innerJoin('part.personnage', 'p')
            ->where('part.gn = :gn')
            ->setParameter('gn', $gn);

        return Population::personnages($qb);
    }

    /**
     * Groupes PJ du GN, y compris ceux qui n'ont encore aucun personnage.
     *
     * @return array<int, string> nom de chaque groupe, indexé par son identifiant
     */
    private function groupes(Gn $gn): array
    {
        $lignes = $this->entityManager
            ->createQueryBuilder()
            ->select('g.id', 'g.nom')
            ->from(GroupeGn::class, 'gg')
            ->innerJoin('gg.groupe', 'g')
            ->where('gg.gn = :gn')
            ->andWhere('g.pj = true OR g.pj IS NULL')
            ->orderBy('g.nom')
            ->setParameter('gn', $gn)
            ->getQuery()
            ->getArrayResult();

        return array_column($lignes, 'nom', 'id');
    }

    /**
     * F3 : soigneurs et combattants de chaque groupe, et les groupes à qui il en manque (D6).
     *
     * @param list<Gn>                                                                        $gns
     * @param list<array<int, string>>                                                        $groupes
     * @param list<array<int, array{groupes: list<int>, familles: array<int, int>}>>          $inscrits
     * @param array<int, array{label: string, type: ?CompetenceFamilyType, niveaux: list<int>}> $familles
     *
     * @return array{list<list<int|string>>, list<list<int|string>>}
     */
    private function composition(array $gns, array $groupes, array $inscrits, array $familles): array
    {
        $soins = array_filter($familles, static fn (array $famille): bool => CompetenceFamilyType::HEALING === $famille['type']);
        $armes = array_filter($familles, static fn (array $famille): bool => \in_array($famille['type'], self::FAMILLES_ARMES, true));

        $effectifs = [];
        $alertes = [];
        foreach ($gns as $i => $gn) {
            foreach ($groupes[$i] as $id => $nom) {
                $membres = array_filter($inscrits[$i], static fn (array $personnage): bool => \in_array($id, $personnage['groupes'], true));
                $soigneurs = \count(array_filter($membres, static fn (array $p): bool => [] !== array_intersect_key($p['familles'], $soins)));
                $combattants = \count(array_filter($membres, static fn (array $p): bool => [] !== array_intersect_key($p['familles'], $armes)));

                $ligne = [(string) $gn->getLabel(), (string) $nom, \count($membres)];
                $effectifs[] = [...$ligne, $soigneurs, $combattants];

                $manque = [];
                if (0 === $soigneurs) {
                    $manque[] = 'Guérison';
                }

                if (0 === $combattants) {
                    $manque[] = 'Armes';
                }

                if ([] !== $manque) {
                    $alertes[] = [...$ligne, implode(' et ', $manque)];
                }
            }
        }

        return [$effectifs, $alertes];
    }

    /**
     * F4 : classes croisées avec le genre et avec la tranche d'âge des personnages.
     *
     * @param list<array<int, array{classe: string, genre: string, age: string}>> $inscrits
     *
     * @return array{list<list<array{label: string, value: int}>>, list<list<array{label: string, value: int}>>}
     */
    private function classes(array $inscrits): array
    {
        $series = ['genre' => [], 'age' => []];
        foreach (['genre', 'age'] as $critere) {
            // Les libellés sont ceux de tous les GN, pour que les colonnes restent alignées
            $libelles = [];
            foreach ($inscrits as $personnages) {
                foreach ($personnages as $personnage) {
                    $libelles[$personnage['classe'] . ' - ' . $personnage[$critere]] = true;
                }
            }

            ksort($libelles);
            foreach ($inscrits as $personnages) {
                $comptes = array_fill_keys(array_keys($libelles), 0);
                foreach ($personnages as $personnage) {
                    ++$comptes[$personnage['classe'] . ' - ' . $personnage[$critere]];
                }

                $serie = [];
                foreach ($comptes as $label => $value) {
                    $serie[] = ['label' => (string) $label, 'value' => $value];
                }

                $series[$critere][] = $serie;
            }
        }

        return [$series['genre'], $series['age']];
    }

    /**
     * Familles triées de la plus rare à la plus répandue au premier GN, puis par nom.
     *
     * @param array<int, array{label: string}> $familles
     * @param list<array<int, int>>            $valeurs  une liste par GN, indexée par famille
     * @param list<string>                     $colonnes
     */
    private function classement(string $titre, array $familles, array $valeurs, array $colonnes, ?int $limite = null): Tableau
    {
        $lignes = [];
        foreach ($familles as $id => $famille) {
            $lignes[] = [$famille['label'], ...array_map(static fn (array $parFamille): int => $parFamille[$id], $valeurs)];
        }

        usort($lignes, static fn (array $a, array $b): int => [$a[1], $a[0]] <=> [$b[1], $b[0]]);

        return new Tableau($titre, ['Famille', ...$colonnes], \array_slice($lignes, 0, $limite));
    }
}
