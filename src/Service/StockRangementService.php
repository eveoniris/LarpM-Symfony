<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockLocalisation;
use App\Entity\StockMouvement;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\User;
use App\Repository\StockRangementRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gestion des rangements. Un rangement appartient toujours à une localisation et son code n'est unique
 * qu'à l'intérieur de cette localisation.
 */
final readonly class StockRangementService
{
    use StockTransactionTrait;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockRangementRepository $rangementRepository,
    ) {
    }

    public function creer(StockLocalisation $localisation, string $nom, string $code, ?string $description = null, bool $actif = true): StockRangement
    {
        if (null === $localisation->getId()) {
            throw new \LogicException('La localisation doit être enregistrée avant de recevoir un rangement.');
        }

        if (true !== $localisation->isActif()) {
            throw new \InvalidArgumentException('Impossible de créer un rangement dans une localisation inactive.');
        }

        $nom = $this->normaliserNom($nom);
        $code = StockLocalisationService::normaliserCode($code);

        if (null !== $this->rangementRepository->findOneByCodeEtLocalisation($code, $localisation)) {
            throw new \InvalidArgumentException(sprintf('Le code « %s » est déjà utilisé par un rangement de cette localisation.', $code));
        }

        $rangement = new StockRangement();
        $rangement
            ->setNom($nom)
            ->setCode($code)
            ->setDescription($this->nettoyer($description))
            ->setLocalisation($localisation)
            ->setActif($actif);

        $this->entityManager->persist($rangement);
        $this->entityManager->flush();

        return $rangement;
    }

    /**
     * Modifie un rangement. Si la localisation change, les objets rangés dedans suivent automatiquement
     * (leur localisation est mise à jour) et un mouvement est enregistré pour chacun.
     *
     * @return int nombre d'objets déplacés avec le rangement
     */
    public function modifier(
        StockRangement $rangement,
        string $nom,
        string $code,
        ?string $description,
        bool $actif,
        StockLocalisation $localisation,
        User $responsable,
    ): int {
        $nom = $this->normaliserNom($nom);
        $code = StockLocalisationService::normaliserCode($code);
        $changeLocalisation = $localisation->getId() !== $rangement->getLocalisation()?->getId();

        $autre = $this->rangementRepository->findOneByCodeEtLocalisation($code, $localisation);
        if (null !== $autre && $autre->getId() !== $rangement->getId()) {
            throw new \InvalidArgumentException(sprintf('Le code « %s » est déjà utilisé par un rangement de la localisation « %s ».', $code, $localisation->getCode()));
        }

        if ($changeLocalisation && true !== $localisation->isActif()) {
            throw new \InvalidArgumentException('La nouvelle localisation est inactive.');
        }

        return (int) $this->transaction(function (EntityManagerInterface $em) use ($rangement, $nom, $code, $description, $actif, $localisation, $responsable, $changeLocalisation): int {
            $deplaces = 0;

            if ($changeLocalisation) {
                /** @var list<StockObjet> $objets */
                $objets = $em
                    ->createQuery('SELECT o FROM ' . StockObjet::class . ' o WHERE o.rangement = :rangement ORDER BY o.id')
                    ->setParameter('rangement', $rangement)
                    ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                    ->getResult();

                $ancienneLocalisation = $rangement->getLocalisation() ?? throw new \LogicException('Ce rangement n’a pas de localisation.');

                // 1) Mouvements : partie « origine », avant de déplacer le rangement.
                $mouvements = [];
                foreach ($objets as $objet) {
                    if ((int) $objet->getNombre() <= 0) {
                        continue;
                    }

                    $mouvement = new StockMouvement();
                    $mouvement
                        ->setObjetOrigine($objet)
                        ->setObjetDestination($objet)
                        ->setQuantite((int) $objet->getNombre())
                        ->setLocalisationOrigine($ancienneLocalisation)
                        ->setLocalisationDestination($localisation)
                        ->setRangementOrigine($rangement)
                        ->setResponsable($responsable)
                        ->setCommentaire(sprintf('Déplacement du rangement %s de %s vers %s.', $rangement->getCode(), $ancienneLocalisation->getCode(), $localisation->getCode()));
                    $mouvements[] = $mouvement;
                }

                // 2) Déplacement du rangement, puis des objets, puis partie « destination » des mouvements.
                $rangement->setLocalisation($localisation);

                foreach ($objets as $objet) {
                    $objet->setLocalisation($localisation);
                    $deplaces++;
                }

                foreach ($mouvements as $mouvement) {
                    $mouvement->setRangementDestination($rangement);
                    $em->persist($mouvement);
                }
            }

            $rangement->setNom($nom)->setCode($code)->setDescription($this->nettoyer($description))->setActif($actif);

            return $deplaces;
        });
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
