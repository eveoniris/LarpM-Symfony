<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Gn;
use App\Entity\Groupe;
use App\Entity\NavireOpus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<NavireOpus>
 */
class NavireOpusRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NavireOpus::class);
    }

    /**
     * Navires de l'opus, d'un seul groupe si demandé, dans l'ordre de leur numéro sur la carte.
     *
     * @return list<NavireOpus>
     */
    public function findPourOpus(Gn $gn, ?Groupe $groupe = null): array
    {
        $query = $this
            ->createQueryBuilder('o')
            ->addSelect('n', 'g', 'z', 'f', 't')
            ->join('o.navire', 'n')
            ->join('n.groupe', 'g')
            ->leftJoin('o.zoneMaritime', 'z')
            ->leftJoin('o.fleuve', 'f')
            ->leftJoin('o.territoire', 't')
            ->where('o.gn = :gn')
            ->setParameter('gn', $gn)
            ->orderBy('g.numero', 'ASC')
            ->addOrderBy('g.id', 'ASC')
            ->addOrderBy('o.indice', 'ASC');
        if (null !== $groupe) {
            $query->andWhere('n.groupe = :groupe')->setParameter('groupe', $groupe);
        }

        return array_values($query->getQuery()->getResult());
    }

    /** Indice du prochain navire du groupe pour cet opus. */
    public function prochainIndice(Groupe $groupe, Gn $gn): int
    {
        return 1
        + (int) $this
            ->createQueryBuilder('o')
            ->select('MAX(o.indice)')
            ->join('o.navire', 'n')
            ->where('n.groupe = :groupe')
            ->andWhere('o.gn = :gn')
            ->setParameter('groupe', $groupe)
            ->setParameter('gn', $gn)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Dernier opus, avant celui-ci, où des navires sont enregistrés. */
    public function findOpusPrecedent(Gn $gn): ?Gn
    {
        /** @var Gn|null $precedent */
        $precedent = $this
            ->getEntityManager()
            ->createQuery('SELECT g FROM App\Entity\Gn g WHERE g.date_debut < :debut AND EXISTS (SELECT 1 FROM App\Entity\NavireOpus o WHERE o.gn = g) ORDER BY g.date_debut DESC')
            ->setParameter('debut', $gn->getDateDebut())
            ->setMaxResults(1)
            ->getOneOrNullResult();

        return $precedent;
    }

    /**
     * Navires de l'opus déjà repris dans un opus plus récent : leur position est figée.
     *
     * @return list<int> ids de NavireOpus
     */
    public function findIdsFiges(Gn $gn): array
    {
        $ids = $this
            ->getEntityManager()
            ->createQuery('SELECT DISTINCT o.id FROM App\Entity\NavireOpus o JOIN App\Entity\NavireOpus s ON s.navire = o.navire JOIN s.gn sg WHERE o.gn = :gn AND sg.date_debut > :debut')
            ->setParameter('gn', $gn)
            ->setParameter('debut', $gn->getDateDebut())
            ->getSingleColumnResult();

        return array_map(intval(...), array_values($ids));
    }
}
