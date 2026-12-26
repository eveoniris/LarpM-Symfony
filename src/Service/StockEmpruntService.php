<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockEmprunt;
use App\Entity\StockEmpruntObjet;
use App\Entity\StockObjet;
use App\Entity\User;
use App\Repository\StockEmpruntRepository;
use App\Repository\StockObjetRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Création des dossiers d'emprunt du nouveau module stock.
 *
 * Règles appliquées (voir la passation, §7) :
 * - le stock physique n'est jamais diminué par un emprunt ;
 * - la quantité empruntée ne peut pas dépasser la quantité disponible ;
 * - un objet n'apparaît qu'une fois par dossier (les lignes identiques sont additionnées) ;
 * - le responsable du retour n'est pas désigné à la création.
 *
 * Verrouillage : dossier inexistant, puis objets triés par identifiant, puis lignes d'emprunt
 * de chaque objet (même ordre que StockRetourService).
 */
final readonly class StockEmpruntService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockObjetRepository $stockObjetRepository,
        private StockEmpruntRepository $stockEmpruntRepository,
    ) {
    }

    /**
     * @param StockEmprunt $emprunt Dossier NON enregistré, rempli (numéro, emprunteur, téléphone, etc.), sans ligne
     * @param list<array{objet: StockObjet, quantite: int}> $lignes
     */
    public function creerEmprunt(StockEmprunt $emprunt, User $responsable, array $lignes): StockEmprunt
    {
        return $this->entityManager->wrapInTransaction(
            function (EntityManagerInterface $em) use ($emprunt, $responsable, $lignes): StockEmprunt {
                if (null !== $emprunt->getId()) {
                    throw new \LogicException('Ce dossier d’emprunt existe déjà.');
                }

                if (!$emprunt->getStockEmpruntObjets()->isEmpty()) {
                    throw new \LogicException('Les objets doivent être transmis au service, pas ajoutés au dossier à l’avance.');
                }

                if ('En cours' !== $emprunt->getStatutDossier()) {
                    throw new \LogicException('Un nouveau dossier d’emprunt doit avoir le statut « En cours ».');
                }

                $numero = trim((string) $emprunt->getNumeroDossier());
                if ('' === $numero) {
                    throw new \InvalidArgumentException('Le numéro de dossier est obligatoire.');
                }

                if ([] === $lignes) {
                    throw new \InvalidArgumentException('Un dossier d’emprunt doit contenir au moins un objet.');
                }

                // Regroupement par objet : un objet = une seule ligne par dossier.
                $objets = [];
                $quantites = [];
                foreach ($lignes as $ligne) {
                    $objet = $ligne['objet'] ?? null;
                    $quantite = $ligne['quantite'] ?? null;

                    if (!$objet instanceof StockObjet || null === $objet->getId()) {
                        throw new \InvalidArgumentException('Chaque ligne doit désigner un objet existant.');
                    }

                    if (!is_int($quantite) || $quantite <= 0) {
                        throw new \InvalidArgumentException('Les quantités doivent être des entiers strictement positifs.');
                    }

                    $id = $objet->getId();
                    $objets[$id] = $objet;
                    $quantites[$id] = ($quantites[$id] ?? 0) + $quantite;
                }

                ksort($objets, SORT_NUMERIC);

                // 1) Verrou des objets (ordre croissant) puis rechargement des valeurs actuelles.
                foreach ($objets as $objet) {
                    $em->lock($objet, LockMode::PESSIMISTIC_WRITE);
                    $em->refresh($objet);
                }

                if (null !== $this->stockEmpruntRepository->findOneByNumeroDossier($numero)) {
                    throw new \InvalidArgumentException(sprintf('Le numéro de dossier « %s » est déjà utilisé.', $numero));
                }

                // 2) Verrou des lignes d'emprunt de chaque objet, puis contrôle des quantités.
                $empruntees = [];
                foreach ($objets as $id => $objet) {
                    $empruntees[$id] = $this->stockObjetRepository->getQuantiteEmprunteeVerrouillee($id);
                }

                foreach ($objets as $id => $objet) {
                    $nom = (string) $objet->getNumero();

                    if (true !== $objet->isEmpruntable()) {
                        throw new \InvalidArgumentException(sprintf('L’objet « %s » n’est pas empruntable.', $nom));
                    }

                    if ('Hors stock' === $objet->getStatut()) {
                        throw new \InvalidArgumentException(sprintf('L’objet « %s » est hors stock.', $nom));
                    }

                    $disponible = max(0, (int) $objet->getNombre() - $empruntees[$id]);
                    if ($quantites[$id] > $disponible) {
                        throw new \InvalidArgumentException(sprintf(
                            'Quantité insuffisante pour « %s » : %d demandé(s), %d disponible(s).',
                            $nom,
                            $quantites[$id],
                            $disponible
                        ));
                    }
                }

                // 3) Création du dossier et de ses lignes (le stock physique n'est pas modifié).
                $emprunt->setResponsablePretSortie($responsable);
                $em->persist($emprunt);

                foreach ($objets as $id => $objet) {
                    $ligne = new StockEmpruntObjet();
                    $ligne->setQuantiteEmpruntee($quantites[$id]);
                    $objet->addStockEmpruntObjet($ligne);
                    $emprunt->addStockEmpruntObjet($ligne);
                    $em->persist($ligne);
                }

                return $emprunt;
            }
        );
    }
}
