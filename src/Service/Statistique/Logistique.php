<?php

declare(strict_types=1);

namespace App\Service\Statistique;

use App\Entity\Gn;
use App\Entity\Participant;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Indicateurs de la page /statistique/logistique (issue 272, lot 1 : G7).
 *
 * Données sensibles : uniquement des totaux, jamais de nom ni de texte libre.
 */
final readonly class Logistique implements TableauxStatistiques
{
    private const array COUCHAGES = [
        'RP' => 'Sur son camp',
        'HRP' => 'Camps HRP',
        'HSJ' => 'Hors site',
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function tableaux(array $gns): array
    {
        $colonnes = array_map(static fn (Gn $gn): string => (string) $gn->getLabel(), $gns);

        return [
            'couchage' => Tableau::comparaison('Couchage', 'Couchage', $colonnes, array_map($this->couchages(...), $gns)),
            'restauration' => Tableau::comparaison('Restauration (participants par formule)', 'Restauration', $colonnes, array_map($this->restaurations(...), $gns)),
        ];
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    private function couchages(Gn $gn): array
    {
        /** @var list<array{couchage: ?string, total: int|string}> $resultats */
        $resultats = $this
            ->requete($gn)
            ->select('part.couchage AS couchage', 'COUNT(part.id) AS total')
            ->groupBy('part.couchage')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $r): array => [
            'label' => self::COUCHAGES[$r['couchage'] ?? ''] ?? ($r['couchage'] ?: 'Non renseigné'),
            'value' => (int) $r['total'],
        ], $resultats);
    }

    /**
     * Un participant avec plusieurs formules est compté une fois dans chacune.
     *
     * @return list<array{label: string, value: int}>
     */
    private function restaurations(Gn $gn): array
    {
        /** @var list<array{label: ?string, total: int|string}> $resultats */
        $resultats = $this
            ->requete($gn)
            ->select('r.label AS label', 'COUNT(DISTINCT part.id) AS total')
            ->leftJoin('part.participantHasRestaurations', 'phr')
            ->leftJoin('phr.restauration', 'r')
            ->groupBy('r.label')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $r): array => [
            'label' => $r['label'] ?? 'Aucune restauration choisie',
            'value' => (int) $r['total'],
        ], $resultats);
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
}
