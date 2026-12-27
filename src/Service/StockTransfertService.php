<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockHistorique;
use App\Entity\StockLocalisation;
use App\Entity\StockMouvement;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\User;
use App\Repository\StockObjetRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Transferts physiques entre localisations / rangements.
 *
 * - Transfert TOTAL (quantité = tout le stock de la fiche) : la fiche change d'emplacement.
 * - Transfert PARTIEL : la fiche d'origine garde le reste, une NOUVELLE fiche (numéro saisi à la main)
 *   reçoit la quantité transférée, avec les mêmes caractéristiques et les mêmes tags.
 * Seules les quantités DISPONIBLES (non empruntées) peuvent être transférées.
 * Dans les deux cas un mouvement est enregistré : l'historique n'est jamais effacé.
 */
final readonly class StockTransfertService
{
    use StockTransactionTrait;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockObjetRepository $objetRepository,
    ) {
    }

    public function transferer(
        StockObjet $objet,
        int $quantite,
        StockLocalisation $localisationDestination,
        ?StockRangement $rangementDestination,
        User $responsable,
        ?string $nouveauNumero = null,
        ?string $commentaire = null,
    ): StockMouvement {
        if (null === $objet->getId()) {
            throw new \LogicException('L’objet doit être enregistré avant un transfert.');
        }

        $nouveauNumero = null === $nouveauNumero ? null : trim($nouveauNumero);
        $commentaire = null === $commentaire || '' === trim($commentaire) ? null : trim($commentaire);

        // Contrôle préalable (sans verrou) : les erreurs courantes sont signalées avant toute transaction.
        $this->controler($objet, $quantite, $localisationDestination, $rangementDestination, $nouveauNumero, $this->objetRepository->getQuantiteEmpruntee((int) $objet->getId()));

        return $this->transaction(function (EntityManagerInterface $em) use (
            $objet,
            $quantite,
            $localisationDestination,
            $rangementDestination,
            $responsable,
            $nouveauNumero,
            $commentaire,
        ): StockMouvement {
            // Verrouillage : l'objet d'abord, puis ses lignes d'emprunt (même ordre que les autres services).
            $em->lock($objet, LockMode::PESSIMISTIC_WRITE);
            $em->refresh($objet);

            $empruntee = $this->objetRepository->getQuantiteEmprunteeVerrouillee((int) $objet->getId());
            $this->controler($objet, $quantite, $localisationDestination, $rangementDestination, $nouveauNumero, $empruntee);

            $nombre = (int) $objet->getNombre();
            $origine = $objet->getLocalisation() ?? throw new \LogicException('Cet objet n’a pas de localisation.');

            $mouvement = new StockMouvement();
            $mouvement
                ->setObjetOrigine($objet)
                ->setQuantite($quantite)
                ->setLocalisationOrigine($origine)
                ->setLocalisationDestination($localisationDestination)
                ->setRangementOrigine($objet->getRangement())
                ->setRangementDestination($rangementDestination)
                ->setResponsable($responsable)
                ->setCommentaire($commentaire);

            if ($quantite === $nombre) {
                // Transfert total : la fiche change d'emplacement (rangement retiré d'abord pour éviter toute incohérence).
                $objet->setRangement(null);
                $objet->setLocalisation($localisationDestination);
                $objet->setRangement($rangementDestination);
                $objet->setSousRangement(null);
                $mouvement->setObjetDestination($objet);
            } else {
                // Transfert partiel : nouvelle fiche pour la quantité transférée.
                $nouvelle = new StockObjet();
                $nouvelle
                    ->setNumero((string) $nouveauNumero)
                    ->setNom((string) $objet->getNom())
                    ->setNature((string) $objet->getNature())
                    ->setDescription($objet->getDescription())
                    ->setPhoto($objet->getPhoto())
                    ->copierComplements($objet)
                    ->setLocalisation($localisationDestination)
                    ->setRangement($rangementDestination)
                    ->setStatut('En stock')
                    ->setEtat((string) $objet->getEtat())
                    ->setCommentaire($objet->getCommentaire())
                    ->setProprietaire((string) $objet->getProprietaire())
                    ->setUnite((string) $objet->getUnite())
                    ->setEmpruntable((bool) $objet->isEmpruntable())
                    ->setLastStock($objet->getLastStock())
                    ->setNombre($quantite);

                foreach ($objet->getTags() as $tag) {
                    $nouvelle->addTag($tag);
                }

                $objet->setNombre($nombre - $quantite);

                $em->persist($nouvelle);
                $em->persist(new StockHistorique($nouvelle, StockHistorique::CREATION, $responsable));
                $mouvement->setObjetDestination($nouvelle);
            }

            $em->persist($mouvement);

            return $mouvement;
        });
    }

    private function controler(
        StockObjet $objet,
        int $quantite,
        StockLocalisation $localisation,
        ?StockRangement $rangement,
        ?string $numero,
        int $empruntee,
    ): void {
        if ($quantite <= 0) {
            throw new \InvalidArgumentException('La quantité à transférer doit être supérieure à zéro.');
        }

        if ('Hors stock' === $objet->getStatut()) {
            throw new \InvalidArgumentException('Cet objet est hors stock : il ne peut pas être transféré.');
        }

        $nombre = (int) $objet->getNombre();
        $disponible = max(0, $nombre - $empruntee);

        if ($quantite > $disponible) {
            throw new \InvalidArgumentException(sprintf('Quantité insuffisante : %d à transférer, %d disponible(s). Les exemplaires empruntés ne peuvent pas être déplacés.', $quantite, $disponible));
        }

        if (true !== $localisation->isActif()) {
            throw new \InvalidArgumentException('La localisation de destination est inactive.');
        }

        if (null !== $rangement) {
            if ($rangement->getLocalisation()?->getId() !== $localisation->getId()) {
                throw new \InvalidArgumentException('Le rangement de destination n’appartient pas à la localisation de destination.');
            }

            if (true !== $rangement->isActif()) {
                throw new \InvalidArgumentException('Le rangement de destination est inactif.');
            }
        }

        if ($objet->getLocalisation()?->getId() === $localisation->getId() && $objet->getRangement()?->getId() === $rangement?->getId()) {
            throw new \InvalidArgumentException('La destination est identique à l’emplacement actuel de l’objet.');
        }

        if ($quantite < $nombre) {
            if (null === $numero || '' === $numero) {
                throw new \InvalidArgumentException('Un transfert partiel crée une nouvelle fiche : le nouveau numéro d’inventaire est obligatoire.');
            }

            if (null !== $this->objetRepository->findOneBy(['numero' => $numero])) {
                throw new \InvalidArgumentException(sprintf('Le numéro « %s » est déjà utilisé.', $numero));
            }
        }
    }
}
