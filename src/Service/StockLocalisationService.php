<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockLocalisation;
use App\Entity\StockLocalisationResponsable;
use App\Entity\StockRangement;
use App\Repository\StockLocalisationRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class StockLocalisationService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockLocalisationRepository $localisationRepository,
    ) {
    }

    public function creer(string $nom, string $code, ?string $description = null, bool $actif = true): StockLocalisation
    {
        $nom = $this->normaliserNom($nom);
        $code = self::normaliserCode($code);

        if (null !== $this->localisationRepository->findOneByCode($code)) {
            throw new \InvalidArgumentException(sprintf('Le code de localisation « %s » est déjà utilisé.', $code));
        }
        if ('ADMIN' === $code) {
            throw new \InvalidArgumentException(sprintf('Le code « %s » est réservé.', $code));
        }

        $localisation = new StockLocalisation();
        $localisation->setNom($nom)->setCode($code)->setDescription($this->nettoyer($description))->setActif($actif);

        $this->entityManager->persist($localisation);
        foreach (StockRangementService::codesParDefaut($code) as $codeRangement) {
            $rangement = (new StockRangement())
                ->decrire($codeRangement)
                ->setLocalisation($localisation);
            $this->entityManager->persist($rangement);
        }
        $this->entityManager->flush();

        return $localisation;
    }

    /**
     * Le code n'est pas modifiable : les numéros d'objets en dépendent.
     */
    public function modifier(StockLocalisation $localisation, string $nom, ?string $description, bool $actif): StockLocalisation
    {
        $localisation->setNom($this->normaliserNom($nom))->setDescription($this->nettoyer($description))->setActif($actif);
        $this->entityManager->flush();

        return $localisation;
    }

    /**
     * Supprime une localisation vide : sans objet, sans rangement et sans historique de mouvement.
     * Les rangements créés automatiquement et jamais décrits ne comptent pas : ils partent avec elle.
     * Ses associations de responsables sont supprimées avec elle.
     *
     * @return int nombre de comptes qui en étaient responsables
     */
    public function supprimer(StockLocalisation $localisation): int
    {
        $compter = fn (string $dql): int => (int) $this->entityManager->createQuery($dql)->setParameter('l', $localisation)->getSingleScalarResult();

        $objets = $compter('SELECT COUNT(o.id) FROM App\\Entity\\StockObjet o WHERE o.localisation = :l');
        $defaut = StockRangementService::codesParDefaut((string) $localisation->getCode());
        $automatiques = $localisation->getStockRangements()->filter(static fn (StockRangement $r): bool => $r->estVierge() && in_array($r->getCode(), $defaut, true));
        $rangements = $localisation->getStockRangements()->count() - $automatiques->count();
        $mouvements = $compter('SELECT COUNT(m.id) FROM App\\Entity\\StockMouvement m WHERE m.localisationOrigine = :l OR m.localisationDestination = :l');

        $raisons = [];
        if ($objets > 0) {
            $raisons[] = sprintf('%d objet(s) y sont rangés', $objets);
        }
        if ($rangements > 0) {
            $raisons[] = sprintf('%d rangement(s) en dépendent', $rangements);
        }
        if ($mouvements > 0) {
            $raisons[] = sprintf('%d mouvement(s) de l’historique y font référence', $mouvements);
        }

        if ([] !== $raisons) {
            throw new \InvalidArgumentException(sprintf(
                'Impossible de supprimer la localisation « %s » : %s. Décochez « Actif » pour ne plus l’utiliser.',
                $localisation->getCode(),
                implode(' ; ', $raisons),
            ));
        }

        // Les associations sont supprimées par l'ORM (et non par une requête directe) pour que
        // le gestionnaire d'entités ne garde aucune association orpheline en mémoire.
        $comptes = 0;
        foreach ($this->entityManager->getRepository(StockLocalisationResponsable::class)->findBy(['localisation' => $localisation]) as $association) {
            $comptes += $association->isActif() ? 1 : 0;
            $association->getResponsable()?->getStockLocalisationResponsables()->removeElement($association);
            $this->entityManager->remove($association);
        }

        foreach ($automatiques as $rangement) {
            $this->entityManager->remove($rangement);
        }

        $this->entityManager->remove($localisation);
        $this->entityManager->flush();

        return $comptes;
    }

    /**
     * Code en majuscules, sans espace : lettres, chiffres, tiret ou underscore (20 caractères maximum).
     */
    public static function normaliserCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ('' === $code) {
            throw new \InvalidArgumentException('Le code est obligatoire.');
        }

        if (1 !== preg_match('/^[A-Z0-9_-]{1,20}$/', $code)) {
            throw new \InvalidArgumentException('Le code ne peut contenir que des lettres, des chiffres, des tirets et des underscores (20 caractères maximum, sans espace).');
        }

        return $code;
    }

    private function normaliserNom(string $nom): string
    {
        $nom = trim($nom);

        if ('' === $nom) {
            throw new \InvalidArgumentException('Le nom est obligatoire.');
        }

        if (mb_strlen($nom) > 100) {
            throw new \InvalidArgumentException('Le nom ne peut pas dépasser 100 caractères.');
        }

        return $nom;
    }

    private function nettoyer(?string $texte): ?string
    {
        $texte = null === $texte ? null : trim($texte);

        return '' === $texte ? null : $texte;
    }
}
