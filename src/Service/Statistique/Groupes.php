<?php

declare(strict_types=1);

namespace App\Service\Statistique;

use App\Entity\Classe;
use App\Entity\ExperienceGain;
use App\Entity\Gn;
use App\Entity\GroupeClasse;
use App\Entity\GroupeGn;
use App\Entity\Participant;
use App\Enum\EffectifGroupe;
use App\Enum\FideliteGroupe;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Indicateurs par groupe (issue 272, lot 2 : Gr1 à Gr6), sur les groupes PJ des GN sélectionnés.
 * Seuls les noms des groupes et des effectifs sont restitués, jamais de joueur ni de personnage.
 */
final readonly class Groupes implements TableauxStatistiques
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function tableaux(array $gns): array
    {
        $groupes = $this->groupes($gns);
        $participants = $this->participants($groupes);
        $personnages = $this->personnages($groupes);
        $xp = $this->xpGagnee($personnages);
        $prevues = $this->classesPrevues($groupes);
        $nomsClasses = $this->nomsClasses($personnages, $prevues);
        [$chronologie, $parcours] = $this->parcours($participants);

        $etats = $fidelites = [];
        $remplissage = $roles = $parts = $fideliteGroupes = $classes = $experience = [];

        foreach ($gns as $gn) {
            $nomGn = $gn->getLabel();
            $compteEtats = array_fill_keys(array_column(EffectifGroupe::cases(), 'value'), 0);
            $compteFidelites = array_fill_keys(array_column(FideliteGroupe::cases(), 'value'), 0);

            foreach ($this->trierParUrgence($groupes[(int) $gn->getId()] ?? [], $participants) as $ligne) {
                ['groupeGn' => $groupeGn, 'etat' => $etat, 'joueurs' => $joueurs, 'places' => $places] = $ligne;
                $groupe = $groupeGn->getGroupe();
                $nom = $groupe->getLabel();
                $inscrits = $participants[(int) $groupeGn->getId()] ?? [];
                $joues = $personnages[(int) $groupeGn->getId()] ?? [];

                // Gr1
                ++$compteEtats[$etat->value];
                $remplissage[] = [$nomGn, $nom, $joueurs, $places, $this->part($joueurs, $places), $etat->value];

                // Gr2
                $roles[] = [$nomGn, $nom, ...$this->roles($groupeGn)];

                // Gr3
                $horsPnj = array_filter($inscrits, static fn (array $p): bool => !$p['pnj']);
                $avecPersonnage = \count(array_intersect_key($horsPnj, $joues));
                $etatsCivils = \count(array_filter($inscrits, static fn (array $p): bool => $p['etatCivil']));
                $parts[] = [
                    $nomGn,
                    $nom,
                    \count($horsPnj),
                    $avecPersonnage,
                    $this->part($avecPersonnage, \count($horsPnj)),
                    $joueurs,
                    $etatsCivils,
                    $this->part($etatsCivils, $joueurs),
                ];

                // Gr4
                $duGroupe = array_fill_keys(array_column(FideliteGroupe::cases(), 'value'), 0);
                foreach ($inscrits as $inscrit) {
                    if (null === $inscrit['user']) {
                        continue;
                    }

                    $fidelite = $this->fidelite($parcours[$inscrit['user']] ?? [], $chronologie, $gn, $groupe->getId())->value;
                    ++$duGroupe[$fidelite];
                    ++$compteFidelites[$fidelite];
                }
                $fideliteGroupes[] = [$nomGn, $nom, ...array_values($duGroupe)];

                // Gr5 et Gr6 : chaque personnage une seule fois
                $uniques = array_column($joues, null, 'id');

                $presentes = array_count_values(array_filter(array_column($uniques, 'classe')));
                $attendues = $prevues[$groupe->getId()] ?? [];
                $lignesClasses = [];
                foreach (array_keys($presentes + $attendues) as $classe) {
                    $prevu = $attendues[$classe] ?? 0;
                    $present = $presentes[$classe] ?? 0;
                    $lignesClasses[] = [$nomGn, $nom, $nomsClasses[$classe] ?? '', $prevu, $present, $present - $prevu];
                }
                usort($lignesClasses, static fn (array $a, array $b): int => $a[2] <=> $b[2]);
                array_push($classes, ...$lignesClasses);

                $xpGroupe = array_sum(array_map(static fn (array $p): int => $xp[$p['id']] ?? 0, $uniques));
                $renommee = array_sum(array_column($uniques, 'renomme'));
                $experience[] = [
                    $nomGn,
                    $nom,
                    \count($uniques),
                    $xpGroupe,
                    $this->moyenne($xpGroupe, \count($uniques)),
                    $renommee,
                    $this->moyenne($renommee, \count($uniques)),
                ];
            }

            $etats[] = $this->serie($compteEtats);
            $fidelites[] = $this->serie($compteFidelites);
        }

        $nomsGn = array_map(static fn (Gn $gn): string => $gn->getLabel(), $gns);

        return [
            'effectifs' => Tableau::comparaison('Groupes par état des effectifs', 'État', $nomsGn, $etats),
            'remplissage' => new Tableau('Remplissage des groupes', ['GN', 'Groupe', 'Joueurs', 'Places', 'Remplissage (%)', 'État'], $remplissage),
            'roles' => new Tableau('Rôles des groupes', ['GN', 'Groupe', 'Suzerain', 'Chef de guerre', 'Intendant', 'Navigateur', 'Eminence grise', 'Diplomate'], $roles),
            'parts' => new Tableau(
                'Personnages et états civils',
                [
                    'GN',
                    'Groupe',
                    'Joueurs hors PNJ',
                    'Avec personnage',
                    'Part avec personnage (%)',
                    'Joueurs',
                    'État civil rempli',
                    'Part état civil (%)',
                ],
                $parts,
            ),
            'fidelite' => Tableau::comparaison('Joueurs par fidélité à leur groupe', 'Fidélité', $nomsGn, $fidelites),
            'fideliteGroupes' => new Tableau('Fidélité par groupe', ['GN', 'Groupe', ...array_column(FideliteGroupe::cases(), 'value')], $fideliteGroupes),
            'classes' => new Tableau('Composition par classe', ['GN', 'Groupe', 'Classe', 'Prévus', 'Présents', 'Écart'], $classes),
            'experience' => new Tableau('XP gagnée et renommée', ['GN', 'Groupe', 'Personnages', 'XP gagnée', 'XP moyenne', 'Renommée', 'Renommée moyenne'], $experience),
        ];
    }

    /**
     * Groupes PJ inscrits à chacun des GN.
     *
     * @param list<Gn> $gns
     *
     * @return array<int, list<GroupeGn>> par id de GN
     */
    private function groupes(array $gns): array
    {
        /** @var list<GroupeGn> $groupeGns */
        $groupeGns = $this->entityManager
            ->createQueryBuilder()
            ->select('gg', 'g', 't', 'resp', 'respPersonnage')
            ->from(GroupeGn::class, 'gg')
            ->innerJoin('gg.groupe', 'g')
            ->leftJoin('g.territoires', 't')
            ->leftJoin('gg.participant', 'resp')
            ->leftJoin('resp.personnage', 'respPersonnage')
            ->where('gg.gn IN (:gns)')
            ->andWhere('g.pj = true OR g.pj IS NULL')
            ->setParameter('gns', $gns)
            ->getQuery()
            ->getResult();

        $parGn = [];
        foreach ($groupeGns as $groupeGn) {
            $parGn[(int) $groupeGn->getGn()?->getId()][] = $groupeGn;
        }

        return $parGn;
    }

    /**
     * Joueurs de chaque groupe, hors aides de camp.
     *
     * @param array<int, list<GroupeGn>> $groupes
     *
     * @return array<int, array<int, array{user: ?int, pnj: bool, etatCivil: bool}>> par GroupeGn puis participant
     */
    private function participants(array $groupes): array
    {
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select('IDENTITY(part.groupeGn) AS groupeGn', 'part.id AS id', 'IDENTITY(part.user) AS user', 'b.label AS billet', 'IDENTITY(u.etatCivil) AS etatCivil')
            ->from(Participant::class, 'part')
            ->leftJoin('part.user', 'u')
            ->where('part.groupeGn IN (:groupeGns)')
            ->setParameter('groupeGns', array_merge([], ...$groupes));

        $parGroupe = [];
        foreach (Population::participants($qb)->getQuery()->getArrayResult() as $ligne) {
            $parGroupe[(int) $ligne['groupeGn']][(int) $ligne['id']] = [
                'user' => null === $ligne['user'] ? null : (int) $ligne['user'],
                // Même règle que Billet::isPnj()
                'pnj' => stripos((string) $ligne['billet'], 'PNJ') > 0,
                'etatCivil' => null !== $ligne['etatCivil'],
            ];
        }

        return $parGroupe;
    }

    /**
     * Personnages PJ vivants joués dans chaque groupe.
     *
     * @param array<int, list<GroupeGn>> $groupes
     *
     * @return array<int, array<int, array{id: int, classe: ?int, renomme: int}>> par GroupeGn puis participant
     */
    private function personnages(array $groupes): array
    {
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select('IDENTITY(part.groupeGn) AS groupeGn', 'part.id AS participant', 'p.id AS id', 'IDENTITY(p.classe) AS classe', 'p.renomme AS renomme')
            ->from(Participant::class, 'part')
            ->innerJoin('part.personnage', 'p')
            ->where('part.groupeGn IN (:groupeGns)')
            ->setParameter('groupeGns', array_merge([], ...$groupes));

        $parGroupe = [];
        foreach (Population::personnages($qb)->getQuery()->getArrayResult() as $ligne) {
            $parGroupe[(int) $ligne['groupeGn']][(int) $ligne['participant']] = [
                'id' => (int) $ligne['id'],
                'classe' => null === $ligne['classe'] ? null : (int) $ligne['classe'],
                'renomme' => (int) $ligne['renomme'],
            ];
        }

        return $parGroupe;
    }

    /**
     * Somme des gains d'XP non supprimés, cumulée à ce jour.
     *
     * @param array<int, array<int, array{id: int, classe: ?int, renomme: int}>> $personnages
     *
     * @return array<int, int> par id de personnage
     */
    private function xpGagnee(array $personnages): array
    {
        $ids = [];
        foreach ($personnages as $duGroupe) {
            foreach ($duGroupe as $personnage) {
                $ids[$personnage['id']] = $personnage['id'];
            }
        }

        $lignes = $this->entityManager
            ->createQueryBuilder()
            ->select('IDENTITY(x.personnage) AS id', 'SUM(x.xp_gain) AS xp')
            ->from(ExperienceGain::class, 'x')
            ->where('x.personnage IN (:ids)')
            ->andWhere('x.deleted_at IS NULL')
            ->groupBy('x.personnage')
            ->setParameter('ids', array_values($ids))
            ->getQuery()
            ->getArrayResult();

        return array_map(intval(...), array_column($lignes, 'xp', 'id'));
    }

    /**
     * @param array<int, list<GroupeGn>> $groupes
     *
     * @return array<int, array<int, int>> nombre de places prévues par groupe puis classe
     */
    private function classesPrevues(array $groupes): array
    {
        $lignes = $this->entityManager
            ->createQueryBuilder()
            ->select('IDENTITY(gc.groupe) AS groupe', 'IDENTITY(gc.classe) AS classe')
            ->from(GroupeClasse::class, 'gc')
            ->where('gc.groupe IN (:groupes)')
            ->setParameter('groupes', array_map(static fn (GroupeGn $gg): int => $gg->getGroupe()->getId(), array_merge([], ...$groupes)))
            ->getQuery()
            ->getArrayResult();

        $prevues = [];
        foreach ($lignes as $ligne) {
            $prevues[(int) $ligne['groupe']][(int) $ligne['classe']] ??= 0;
            ++$prevues[(int) $ligne['groupe']][(int) $ligne['classe']];
        }

        return $prevues;
    }

    /**
     * @param array<int, array<int, array{id: int, classe: ?int, renomme: int}>> $personnages
     * @param array<int, array<int, int>>                                        $prevues
     *
     * @return array<int, string> par id de classe
     */
    private function nomsClasses(array $personnages, array $prevues): array
    {
        $ids = [];
        foreach ($personnages as $duGroupe) {
            $ids += array_flip(array_filter(array_column($duGroupe, 'classe')));
        }
        foreach ($prevues as $duGroupe) {
            $ids += $duGroupe;
        }

        $noms = [];
        foreach ($this->entityManager->getRepository(Classe::class)->findBy(['id' => array_keys($ids)]) as $classe) {
            $noms[(int) $classe->getId()] = $classe->getLabel();
        }

        return $noms;
    }

    /**
     * Participations passées des joueurs concernés, hors aides de camp.
     *
     * @param array<int, array<int, array{user: ?int, pnj: bool, etatCivil: bool}>> $participants
     *
     * @return array{list<int>, array<int, array<int, list<int>>>} les GN du plus ancien au plus récent,
     *                                                            puis les groupes par joueur et par GN
     */
    private function parcours(array $participants): array
    {
        $users = [];
        foreach ($participants as $duGroupe) {
            $users += array_flip(array_filter(array_column($duGroupe, 'user')));
        }

        // Un GN auquel personne n'a participé ne peut pas avoir été « manqué »
        $chronologieQb = $this->entityManager
            ->createQueryBuilder()
            ->select('DISTINCT gn.id AS id', 'gn.date_debut AS dateDebut')
            ->from(Participant::class, 'part')
            ->innerJoin('part.gn', 'gn')
            ->orderBy('dateDebut', 'ASC')
            ->addOrderBy('id', 'ASC');
        $chronologie = Population::participants($chronologieQb)
            ->getQuery()
            ->getArrayResult();

        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select('IDENTITY(part.user) AS user', 'IDENTITY(part.gn) AS gn', 'IDENTITY(gg.groupe) AS groupe')
            ->from(Participant::class, 'part')
            ->innerJoin('part.groupeGn', 'gg')
            ->where('part.user IN (:users)')
            ->setParameter('users', array_keys($users));

        $parcours = [];
        foreach (Population::participants($qb)->getQuery()->getArrayResult() as $ligne) {
            $parcours[(int) $ligne['user']][(int) $ligne['gn']][] = (int) $ligne['groupe'];
        }

        return [array_map(intval(...), array_column($chronologie, 'id')), $parcours];
    }

    /**
     * @param array<int, list<int>> $parcours    groupes du joueur par GN
     * @param list<int>             $chronologie
     */
    private function fidelite(array $parcours, array $chronologie, Gn $gn, int $groupe): FideliteGroupe
    {
        $historique = [];
        foreach ($chronologie as $id) {
            if ($id === $gn->getId()) {
                break;
            }

            $rejoints = $parcours[$id] ?? [];
            $historique[] = \in_array($groupe, $rejoints, true) ? $groupe : $rejoints[0] ?? null;
        }
        $historique[] = $groupe;

        return FideliteGroupe::pour($historique);
    }

    /**
     * Gr1 : les groupes les plus en difficulté d'abord.
     *
     * @param list<GroupeGn>                   $groupeGns
     * @param array<int, array<int, mixed>>    $participants
     *
     * @return list<array{groupeGn: GroupeGn, etat: EffectifGroupe, joueurs: int, places: int}>
     */
    private function trierParUrgence(array $groupeGns, array $participants): array
    {
        $lignes = array_map(
            static function (GroupeGn $groupeGn) use ($participants): array {
                $joueurs = \count($participants[(int) $groupeGn->getId()] ?? []);
                // Pas GroupeGn::getPlaceTotal(), qui recharge tous les GN de chaque groupe
                $places = (int) ($groupeGn->getPlacesMax() ?? $groupeGn->getGroupe()->getPlaceCalculee($groupeGn->getGn()));

                return [
                    'groupeGn' => $groupeGn,
                    'etat' => EffectifGroupe::pour($joueurs, $places),
                    'joueurs' => $joueurs,
                    'places' => $places,
                ];
            },
            $groupeGns,
        );

        usort(
            $lignes,
            static fn (array $a, array $b): int => (
                [
                    $a['etat']->rang(),
                    $a['joueurs'],
                    $a['groupeGn']->getGroupe()->getLabel(),
                ] <=> [
                    $b['etat']->rang(),
                    $b['joueurs'],
                    $b['groupeGn']->getGroupe()->getLabel(),
                ]
            ),
        );

        return $lignes;
    }

    /**
     * Gr2 : seul le suzerain est un rôle clé, les autres rôles vides sont informatifs.
     *
     * @return list<string>
     */
    private function roles(GroupeGn $groupeGn): array
    {
        $suzerain = match (true) {
            null !== $groupeGn->getSuzerain() => 'Nommé',
            null !== $groupeGn->getParticipant() => 'Responsable (par défaut)',
            default => 'Manquant',
        };

        return [
            $suzerain,
            ...array_map(static fn (?object $role): string => null === $role ? 'Vide' : 'Pourvu', [
                $groupeGn->getConnetable(),
                $groupeGn->getIntendant(),
                $groupeGn->getNavigateur(),
                $groupeGn->getCamarilla(),
                $groupeGn->getDiplomate(),
            ]),
        ];
    }

    /**
     * @param array<string, int> $comptes
     *
     * @return list<array{label: string, value: int}>
     */
    private function serie(array $comptes): array
    {
        return array_map(static fn (string $label, int $value): array => ['label' => $label, 'value' => $value], array_keys($comptes), array_values($comptes));
    }

    private function part(int $nombre, int $total): int|string
    {
        return 0 === $total ? '' : (int) round((100 * $nombre) / $total);
    }

    private function moyenne(int $somme, int $nombre): float|string
    {
        return 0 === $nombre ? '' : round($somme / $nombre, 1);
    }
}
