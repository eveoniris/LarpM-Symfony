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

    public function creer(string $nom, ?string $description = null, bool $actif = true, ?string $famille = null): StockTag
    {
        $nom = $this->normaliserNom($nom);
        $famille = $this->normaliserFamille($famille);

        if (null !== $this->tagRepository->findOneByNom($nom, $famille)) {
            throw new \InvalidArgumentException(sprintf('L’étiquette « %s » existe déjà %s.', $nom, null === $famille ? 'sans famille' : 'dans la famille « ' . $famille . ' »'));
        }

        $tag = new StockTag();
        $tag->setNom($nom)->setFamille($famille)->setDescription($this->nettoyer($description))->setActif($actif);

        $this->entityManager->persist($tag);
        $this->entityManager->flush();

        return $tag;
    }

    public function modifier(StockTag $tag, string $nom, ?string $description, bool $actif, ?string $famille): StockTag
    {
        $nom = $this->normaliserNom($nom);
        $famille = $this->normaliserFamille($famille);

        $autre = $this->tagRepository->findOneByNom($nom, $famille);
        if (null !== $autre && $autre->getId() !== $tag->getId()) {
            throw new \InvalidArgumentException(sprintf('L’étiquette « %s » existe déjà %s.', $nom, null === $famille ? 'sans famille' : 'dans la famille « ' . $famille . ' »'));
        }

        $tag->setNom($nom)->setFamille($famille)->setDescription($this->nettoyer($description))->setActif($actif);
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
            throw new \InvalidArgumentException('Le nom de l’étiquette est obligatoire.');
        }

        if (mb_strlen($nom) > 50) {
            throw new \InvalidArgumentException('Le nom de l’étiquette ne peut pas dépasser 50 caractères.');
        }

        return $nom;
    }

    /**
     * Une famille déjà connue garde son orthographe, quelles que soient les majuscules saisies.
     */
    private function normaliserFamille(?string $famille): ?string
    {
        $famille = $this->nettoyer($famille);
        if (null === $famille) {
            return null;
        }

        if (mb_strlen($famille) > 50) {
            throw new \InvalidArgumentException('Le nom de la famille ne peut pas dépasser 50 caractères.');
        }

        foreach ($this->tagRepository->familles() as $connue) {
            if (mb_strtolower($connue) === mb_strtolower($famille)) {
                return $connue;
            }
        }

        return $famille;
    }

    private function nettoyer(?string $texte): ?string
    {
        $texte = null === $texte ? null : trim($texte);

        return '' === $texte ? null : $texte;
    }
}
