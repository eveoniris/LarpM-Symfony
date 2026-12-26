<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StockObjet;
use App\Entity\StockTag;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockTag>
 */
class StockTagRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StockTag::class);
    }

    /**
     * Liste tous les tags actifs.
     *
     * @return list<StockTag>
     */
    public function findTagsActifs(): array
    {
        return $this
            ->createQueryBuilder('t')
            ->andWhere('t.actif = :actif')
            ->setParameter('actif', true)
            ->orderBy('t.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche un tag par son nom.
     */
    public function findOneByNom(string $nom): ?StockTag
    {
        return $this
            ->createQueryBuilder('t')
            ->andWhere('LOWER(t.nom) = LOWER(:nom)')
            ->setParameter('nom', trim($nom))
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Recherche des tags dont le nom contient le texte fourni.
     *
     * @return list<StockTag>
     */
    public function findByNom(string $nom): array
    {
        return $this
            ->createQueryBuilder('t')
            ->andWhere('LOWER(t.nom) LIKE LOWER(:nom)')
            ->setParameter('nom', '%' . trim($nom) . '%')
            ->orderBy('t.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Liste les tags associés à un objet.
     *
     * @return list<StockTag>
     */
    public function findByObjet(StockObjet $objet): array
    {
        return $this
            ->createQueryBuilder('t')
            ->innerJoin('t.stockObjets', 'o')
            ->andWhere('o = :objet')
            ->setParameter('objet', $objet)
            ->orderBy('t.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Liste les objets associés à un tag.
     *
     * @return list<StockObjet>
     */
    public function findObjetsByTag(StockTag $tag): array
    {
        return $this
            ->createQueryBuilder('t')
            ->innerJoin('t.stockObjets', 'o')
            ->addSelect('o')
            ->andWhere('t = :tag')
            ->setParameter('tag', $tag)
            ->getQuery()
            ->getResult();
    }

    /**
     * Vérifie si un tag portant ce nom existe déjà.
     */
    public function existeDeja(string $nom): bool
    {
        return $this->findOneByNom($nom) !== null;
    }
}
