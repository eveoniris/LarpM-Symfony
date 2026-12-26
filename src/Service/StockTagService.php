<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockTag;
use App\Repository\StockTagRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Création et gestion des tags. L'affectation des tags aux objets est faite par StockObjetService
 * et n'autorise QUE les tags créés ici.
 */
final readonly class StockTagService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockTagRepository $tagRepository,
    ) {
    }

    public function creer(string $nom, ?string $description = null, bool $actif = true): StockTag
    {
        $nom = $this->normaliserNom($nom);

        if (null !== $this->tagRepository->findOneByNom($nom)) {
            throw new \InvalidArgumentException(sprintf('Le tag « %s » existe déjà.', $nom));
        }

        $tag = new StockTag();
        $tag->setNom($nom)->setDescription($this->nettoyer($description))->setActif($actif);

        $this->entityManager->persist($tag);
        $this->entityManager->flush();

        return $tag;
    }

    public function modifier(StockTag $tag, string $nom, ?string $description, bool $actif): StockTag
    {
        $nom = $this->normaliserNom($nom);

        $autre = $this->tagRepository->findOneByNom($nom);
        if (null !== $autre && $autre->getId() !== $tag->getId()) {
            throw new \InvalidArgumentException(sprintf('Le tag « %s » existe déjà.', $nom));
        }

        $tag->setNom($nom)->setDescription($this->nettoyer($description))->setActif($actif);
        $this->entityManager->flush();

        return $tag;
    }

    /**
     * Supprime une étiquette uniquement si aucun objet ne l'utilise (sinon : la désactiver).
     */
    public function supprimer(StockTag $tag): void
    {
        $nombre = (int) $this->entityManager
            ->createQuery('SELECT COUNT(o.id) FROM App\\Entity\\StockObjet o JOIN o.tags t WHERE t = :tag')
            ->setParameter('tag', $tag)
            ->getSingleScalarResult();

        if ($nombre > 0) {
            throw new \InvalidArgumentException(sprintf(
                'Impossible de supprimer l’étiquette « %s » : %d objet(s) l’utilisent. Retirez-la de ces objets, ou décochez « Active » pour ne plus la proposer.',
                $tag->getNom(),
                $nombre,
            ));
        }

        $this->entityManager->remove($tag);
        $this->entityManager->flush();
    }

    private function normaliserNom(string $nom): string
    {
        $nom = trim($nom);

        if ('' === $nom) {
            throw new \InvalidArgumentException('Le nom du tag est obligatoire.');
        }

        if (mb_strlen($nom) > 50) {
            throw new \InvalidArgumentException('Le nom du tag ne peut pas dépasser 50 caractères.');
        }

        return $nom;
    }

    private function nettoyer(?string $texte): ?string
    {
        $texte = null === $texte ? null : trim($texte);

        return '' === $texte ? null : $texte;
    }
}
