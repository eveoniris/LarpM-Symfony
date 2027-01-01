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
     * Étiquettes rangées par famille (ordre de la nomenclature, puis autres familles, puis sans famille) et par nom.
     *
     * @return list<StockTag>
     */
    public function parFamille(bool $activesSeulement): array
    {
        $requete = $this->createQueryBuilder('t')->orderBy('t.nom', 'ASC');
        if ($activesSeulement) {
            $requete->andWhere('t.actif = true');
        }

        /** @var list<StockTag> $tags */
        $tags = $requete->getQuery()->getResult();
        $rangs = array_flip(StockTag::FAMILLES);
        $cle = static fn (StockTag $tag): array => null === $tag->getFamille() ? [PHP_INT_MAX, ''] : [$rangs[$tag->getFamille()] ?? count($rangs), $tag->getFamille()];
        usort($tags, static fn (StockTag $a, StockTag $b): int => $cle($a) <=> $cle($b));

        return $tags;
    }

    /**
     * Familles proposées : celles de la nomenclature, puis celles ajoutées depuis.
     *
     * @return list<string>
     */
    public function familles(): array
    {
        /** @var list<string> $utilisees */
        $utilisees = $this
            ->createQueryBuilder('t')
            ->select('DISTINCT t.famille')
            ->andWhere('t.famille IS NOT NULL')
            ->orderBy('t.famille', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_unique([...StockTag::FAMILLES, ...$utilisees]));
    }

    /**
     * Recherche une étiquette par son nom, dans une famille (null = parmi les étiquettes sans famille).
     */
    public function findOneByNom(string $nom, ?string $famille): ?StockTag
    {
        $requete = $this
            ->createQueryBuilder('t')
            ->andWhere('LOWER(t.nom) = LOWER(:nom)')
            ->setParameter('nom', trim($nom))
            ->setMaxResults(1);
        if (null === $famille) {
            $requete->andWhere('t.famille IS NULL');
        } else {
            $requete->andWhere('t.famille = :famille')->setParameter('famille', $famille);
        }

        /** @var StockTag|null $tag */
        $tag = $requete->getQuery()->getOneOrNullResult();

        return $tag;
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
}
