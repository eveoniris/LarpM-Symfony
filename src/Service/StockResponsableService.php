<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockLocalisation;
use App\Entity\StockLocalisationResponsable;
use App\Entity\User;
use App\Repository\StockLocalisationResponsableRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Responsables des localisations. Une association existante n'est jamais supprimée :
 * elle est désactivée puis réactivée, pour conserver l'historique.
 */
final readonly class StockResponsableService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockLocalisationResponsableRepository $responsableRepository,
    ) {
    }

    public function affecter(StockLocalisation $localisation, User $responsable): StockLocalisationResponsable
    {
        if (null === $localisation->getId()) {
            throw new \LogicException('La localisation doit être enregistrée avant d’avoir des responsables.');
        }

        $association = $this->responsableRepository->findOneBy([
            'localisation' => $localisation,
            'responsable' => $responsable,
        ]);

        if (null !== $association) {
            if ($association->isActif()) {
                throw new \InvalidArgumentException('Cet utilisateur est déjà responsable de cette localisation.');
            }

            $association->setActif(true);
            $this->entityManager->flush();

            return $association;
        }

        $association = new StockLocalisationResponsable();
        $association->setResponsable($responsable)->setActif(true);
        $localisation->addStockLocalisationResponsable($association);

        $this->entityManager->persist($association);
        $this->entityManager->flush();

        return $association;
    }

    /**
     * Active ou désactive une association (jamais de suppression).
     */
    public function definirActif(StockLocalisationResponsable $association, bool $actif): void
    {
        $association->setActif($actif);
        $this->entityManager->flush();
    }
}
