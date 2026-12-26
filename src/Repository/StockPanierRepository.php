<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StockEmprunt;
use App\Entity\StockPanier;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockPanier>
 */
class StockPanierRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StockPanier::class);
    }

    public function trouverEnCours(User $utilisateur): ?StockPanier
    {
        return $this->findOneBy(['utilisateur' => $utilisateur, 'statut' => StockPanier::STATUT_EN_COURS]);
    }

    /**
     * Demandes déjà validées par l'emprunteur (hors panier en préparation), les plus récentes d'abord.
     *
     * @return list<StockPanier>
     */
    public function demandesDe(User $utilisateur): array
    {
        return $this
            ->createQueryBuilder('p')
            ->andWhere('p.utilisateur = :u')
            ->andWhere('p.statut <> :c')
            ->setParameter('u', $utilisateur)
            ->setParameter('c', StockPanier::STATUT_EN_COURS)
            ->orderBy('p.dateDemande', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<StockPanier>
     */
    public function demandesParStatut(?string $statut): array
    {
        $qb = $this->createQueryBuilder('p')->andWhere('p.statut <> :c')->setParameter('c', StockPanier::STATUT_EN_COURS);
        if (null !== $statut) {
            $qb->andWhere('p.statut = :s')->setParameter('s', $statut);
        }

        return $qb->orderBy('p.dateDemande', 'ASC')->addOrderBy('p.id', 'ASC')->getQuery()->getResult();
    }

    public function compterParStatut(string $statut): int
    {
        return (int) $this
            ->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.statut = :s')
            ->setParameter('s', $statut)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function compterLignes(User $utilisateur): int
    {
        return (int) $this
            ->getEntityManager()
            ->createQuery('SELECT COUNT(l.id) FROM App\Entity\StockPanierObjet l JOIN l.panier p WHERE p.utilisateur = :u AND p.statut = :s')
            ->setParameter('u', $utilisateur)
            ->setParameter('s', StockPanier::STATUT_EN_COURS)
            ->getSingleScalarResult();
    }

    /**
     * Plus grand numéro de séquence déjà attribué pour un préfixe « EMP-AAAA-MM- » (demandes ET dossiers).
     */
    public function dernierNumeroSequence(string $prefixe): int
    {
        $max = 0;
        $requetes = [
            ['SELECT p.numeroDemande AS n FROM ' . StockPanier::class . ' p WHERE p.numeroDemande LIKE :p'],
            ['SELECT e.numeroDossier AS n FROM ' . StockEmprunt::class . ' e WHERE e.numeroDossier LIKE :p'],
        ];
        foreach ($requetes as [$dql]) {
            $lignes = $this
                ->getEntityManager()
                ->createQuery($dql)
                ->setParameter('p', $prefixe . '%')
                ->getScalarResult();
            foreach ($lignes as $ligne) {
                if (preg_match('/^' . preg_quote($prefixe, '/') . '(\d+)$/', (string) $ligne['n'], $m)) {
                    $max = max($max, (int) $m[1]);
                }
            }
        }

        return $max;
    }
}
