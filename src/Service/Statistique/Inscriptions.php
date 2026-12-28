<?php

declare(strict_types=1);

namespace App\Service\Statistique;

use App\Entity\Gn;
use App\Entity\Participant;
use App\Repository\GnRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Indicateurs de la page /statistique/inscriptions (issue 272, lot 1 : G1 à G5).
 *
 * Les semaines sont comptées à rebours de la date de début de chaque GN (S-1 : les 7 jours qui
 * précèdent le jeu), pour que des GN d'années différentes soient comparables.
 */
final readonly class Inscriptions implements TableauxStatistiques
{
    private const string APRES = 'Après le début du jeu';
    private const string SANS_DATE_GN = 'Date du GN inconnue';
    private const string SANS_DATE = 'Date inconnue';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private GnRepository $gnRepository,
    ) {
    }

    public function tableaux(array $gns): array
    {
        $colonnes = array_map(static fn (Gn $gn): string => (string) $gn->getLabel(), $gns);
        $participations = array_map($this->participations(...), $gns);

        $inscriptions = [];
        $billets = [];
        foreach ($gns as $index => $gn) {
            $inscriptions[] = array_map(fn (array $p): string => $this->semaine($gn, $p['inscription']), $participations[$index]);
            $billets[] = array_map(fn (array $p): string => $this->semaine($gn, $p['dateBillet']), array_filter($participations[$index], static fn (array $p): bool => null !== $p['billet']));
        }

        return [
            'rythme' => $this->parSemaine('Inscriptions par semaine avant le jeu', $colonnes, $inscriptions),
            'cumul' => $this->cumul($gns, $colonnes, $inscriptions),
            'avance' => $this->avance($gns, $participations),
            'billets' => Tableau::comparaison('Billets pris', 'Billet', $colonnes, array_map(static fn (array $liste): array => array_map(static fn (array $p): array => [
                'label' => $p['billet'] ?? 'Sans billet',
                'value' => 1,
            ], $liste), $participations)),
            'dateBillet' => $this->parSemaine('Prise des billets par semaine avant le jeu', $colonnes, $billets),
            'manques' => $this->manques($gns, $colonnes),
            'joueurs' => $this->joueurs($gns, $colonnes),
        ];
    }

    /**
     * @return list<array{inscription: ?\DateTimeInterface, dateBillet: ?\DateTimeInterface, billet: ?string}>
     */
    private function participations(Gn $gn): array
    {
        /** @var list<array{inscription: ?\DateTimeInterface, dateBillet: ?\DateTimeInterface, billet: ?string}> */
        return $this
            ->requete($gn)
            ->select('part.subscription_date AS inscription', 'part.billet_date AS dateBillet', 'b.label AS billet')
            ->getQuery()
            ->getArrayResult();
    }

    private function requete(Gn $gn): QueryBuilder
    {
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->from(Participant::class, 'part')
            ->where('part.gn = :gn')
            ->setParameter('gn', $gn);

        return Population::participants($qb);
    }

    /** Nombre de jours entre la date et le début du jeu, négatif après le début. */
    private function joursAvant(\DateTimeInterface $debut, \DateTimeInterface $date): int
    {
        $minuit = static fn (\DateTimeInterface $d): \DateTimeImmutable => \DateTimeImmutable::createFromInterface($d)
            ->setTime(0, 0);

        return (int) $minuit($date)->diff($minuit($debut))->format('%r%a');
    }

    private function semaine(Gn $gn, ?\DateTimeInterface $date): string
    {
        if (null === $gn->getDateDebut()) {
            return self::SANS_DATE_GN;
        }

        if (null === $date) {
            return self::SANS_DATE;
        }

        $jours = $this->joursAvant($gn->getDateDebut(), $date);

        return $jours < 0 ? self::APRES : 'S-' . intdiv($jours + 6, 7);
    }

    /**
     * Libellés des semaines, de la plus ancienne (au moins une inscription) jusqu'au jeu.
     *
     * @param list<array<array-key, string>> $series
     *
     * @return list<string>
     */
    private function semaines(array $series): array
    {
        $numeros = [];
        foreach (array_merge([], ...array_map(array_values(...), $series)) as $libelle) {
            if (str_starts_with($libelle, 'S-')) {
                $numeros[] = (int) substr($libelle, 2);
            }
        }

        if ([] === $numeros) {
            return [];
        }

        return array_map(static fn (int $n): string => 'S-' . $n, range(max($numeros), 0));
    }

    /**
     * @param list<string>                   $colonnes
     * @param list<array<array-key, string>> $series   la semaine de chaque inscription, une série par GN
     */
    private function parSemaine(string $titre, array $colonnes, array $series): Tableau
    {
        $comptes = array_map(array_count_values(...), $series);

        $lignes = [];
        foreach ([...$this->semaines($series), self::APRES, self::SANS_DATE, self::SANS_DATE_GN] as $semaine) {
            $ligne = array_map(static fn (array $compte): int => $compte[$semaine] ?? 0, $comptes);
            // Les lignes hors calendrier ne sont affichées que si elles servent.
            if (str_starts_with($semaine, 'S-') || array_sum($ligne) > 0) {
                $lignes[] = [$semaine, ...$ligne];
            }
        }

        return new Tableau($titre, ['Semaine', ...$colonnes], $lignes, ordonne: true);
    }

    /**
     * Cumul semaine par semaine. Les semaines pas encore atteintes d'un GN à venir restent vides.
     *
     * @param non-empty-list<Gn>             $gns
     * @param list<string>                   $colonnes
     * @param list<array<array-key, string>> $series
     */
    private function cumul(array $gns, array $colonnes, array $series): Tableau
    {
        $comptes = array_map(array_count_values(...), $series);
        $aujourdhui = new \DateTimeImmutable('today');
        $atteintes = array_map(fn (Gn $gn): ?int => null === $gn->getDateDebut()
            ? null
            : intdiv(max(0, $this->joursAvant($gn->getDateDebut(), $aujourdhui)) + 6, 7), $gns);

        $totaux = array_fill(0, \count($gns), 0);
        $lignes = [];
        foreach ($this->semaines($series) as $semaine) {
            $ligne = [$semaine];
            foreach ($comptes as $index => $compte) {
                $totaux[$index] += $compte[$semaine] ?? 0;
                $ligne[] =
                    null === $atteintes[$index] || (int) substr($semaine, 2) < $atteintes[$index]
                        ? ''
                        : $totaux[$index];
            }

            $lignes[] = $ligne;
        }

        return new Tableau('Inscriptions cumulées avant le jeu', ['Semaine', ...$colonnes], $lignes, ordonne: true);
    }

    /**
     * Inscrits de chaque GN à la même distance du jeu que le GN de référence aujourd'hui
     * (le jour du début pour un GN de référence passé).
     *
     * @param non-empty-list<Gn>                                  $gns
     * @param list<list<array{inscription: ?\DateTimeInterface}>> $participations
     */
    private function avance(array $gns, array $participations): Tableau
    {
        $debutReference = $gns[0]->getDateDebut();
        if (null === $debutReference) {
            return new Tableau('Avance ou retard', ['GN', 'Inscrits'], [], ordonne: true);
        }

        $distance = max(0, $this->joursAvant($debutReference, new \DateTimeImmutable('today')));

        $lignes = [];
        $reference = 0;
        foreach ($gns as $index => $gn) {
            $debut = $gn->getDateDebut();
            if (null === $debut) {
                continue;
            }

            $inscrits = \count(array_filter($participations[$index], fn (array $p): bool => null !== $p['inscription'] && $this->joursAvant($debut, $p['inscription']) >= $distance));

            $libelle = (string) $gn->getLabel();
            if (0 === $index) {
                $reference = $inscrits;
            } else {
                $libelle .= \sprintf(' (écart %+d)', $reference - $inscrits);
            }

            $lignes[] = [$libelle, $inscrits];
        }

        return new Tableau(\sprintf('Avance ou retard : inscrits à J-%d (écart : référence moins ce GN)', $distance), ['GN', 'Inscrits'], $lignes, ordonne: true);
    }

    /**
     * @param non-empty-list<Gn> $gns
     * @param list<string>       $colonnes
     */
    private function manques(array $gns, array $colonnes): Tableau
    {
        // Les PNJ n'ont pas à avoir de personnage.
        $pj = 'b.id IS NULL OR NOT (' . \sprintf(Population::SQL_PNJ, 'b') . ')';

        $indicateurs = [
            'Sans billet' => ['COUNT(part.id)', 'part.billet IS NULL'],
            'Sans groupe' => ['COUNT(part.id)', 'part.groupeGn IS NULL'],
            'Sans personnage (hors PNJ)' => ['COUNT(part.id)', 'part.personnage IS NULL AND (' . $pj . ')'],
            'Joueurs sans état civil (état actuel)' => ['COUNT(DISTINCT u.id)', 'u.etatCivil IS NULL'],
        ];

        $lignes = [];
        foreach ($indicateurs as $libelle => [$select, $condition]) {
            $lignes[] = [
                $libelle,
                ...array_map(
                    fn (Gn $gn): int => (int) $this
                        ->requete($gn)
                        ->select($select)
                        ->innerJoin('part.user', 'u')
                        ->andWhere($condition)
                        ->getQuery()
                        ->getSingleScalarResult(),
                    $gns,
                ),
            ];
        }

        return new Tableau('Reste à faire avant le jeu', ['Ce qui manque', ...$colonnes], $lignes, ordonne: true);
    }

    /**
     * Un joueur est nouveau s'il n'a participé à aucun GN antérieur, sélectionné ou non.
     *
     * @param non-empty-list<Gn> $gns
     * @param list<string>       $colonnes
     */
    private function joueurs(array $gns, array $colonnes): Tableau
    {
        $nouveaux = ['Nouveaux joueurs'];
        $revenants = ['Revenants'];
        $perdus = ['Inscrits au GN précédent, non réinscrits'];

        foreach ($gns as $gn) {
            if (null === $gn->getDateDebut()) {
                $nouveaux[] = '';
                $revenants[] = '';
                $perdus[] = '';
                continue;
            }

            $inscrits = $this->utilisateurs($gn);
            $anciens = \count(array_intersect($inscrits, $this->utilisateursAvant($gn->getDateDebut())));
            $precedent = $this->gnRepository->findPrecedent($gn);

            $nouveaux[] = \count($inscrits) - $anciens;
            $revenants[] = $anciens;
            $perdus[] = null === $precedent ? '' : \count(array_diff($this->utilisateurs($precedent), $inscrits));
        }

        return new Tableau('Nouveaux joueurs et revenants', ['Indicateur', ...$colonnes], [$nouveaux, $revenants, $perdus], ordonne: true);
    }

    /**
     * @return list<int>
     */
    private function utilisateurs(Gn $gn): array
    {
        $ids = $this->requete($gn)->select('DISTINCT IDENTITY(part.user)')->getQuery()->getSingleColumnResult();

        return array_values(array_map(intval(...), $ids));
    }

    /**
     * @return list<int>
     */
    private function utilisateursAvant(\DateTimeInterface $debut): array
    {
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select('DISTINCT IDENTITY(part.user)')
            ->from(Participant::class, 'part')
            ->innerJoin('part.gn', 'g')
            ->where('g.date_debut < :debut')
            ->setParameter('debut', $debut);

        $ids = Population::participants($qb)->getQuery()->getSingleColumnResult();

        return array_values(array_map(intval(...), $ids));
    }
}
