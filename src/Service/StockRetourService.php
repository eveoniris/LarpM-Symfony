<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockEmprunt;
use App\Entity\StockEmpruntObjet;
use App\Entity\StockHistorique;
use App\Entity\StockObjet;
use App\Entity\StockRetour;
use App\Entity\StockRetourObjet;
use App\Entity\User;
use App\Repository\StockObjetRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class StockRetourService
{
    use StockTransactionTrait;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockObjetRepository $stockObjetRepository,
        private StockPersonneService $personnes,
        private StockDossierService $dossiers,
    ) {
    }

    /**
     * Enregistre un retour, éventuellement partiel, et met à jour les stocks.
     *
     * Le « commentaire » facultatif d'une ligne s'ajoute à celui de la fiche de l'objet, précédé de la date du retour.
     * L'état de la fiche ne change que si tout le stock de l'objet revient dans un même état : sinon il décrirait mal
     * les autres unités, et le détail reste dans le dossier.
     *
     * @param User                       $responsable      personne connectée, qui enregistre le retour
     * @param list<array<string, mixed>> $lignes           (empruntObjet, quantite, etatReception, commentaire)
     * @param string|null                $nomResponsable   personne qui a reçu les objets, si ce n'est pas la personne connectée
     * @param array<string, mixed>       $caution          modePaiementCaution, montantRetenu (seules les clés présentes changent) ; le montant de la caution ne change pas au retour
     */
    public function enregistrerRetour(
        StockEmprunt $emprunt,
        User $responsable,
        array $lignes,
        ?string $commentaire = null,
        ?string $nomResponsable = null,
        array $caution = [],
    ): StockRetour {
        $nomLibre = $this->personnes->normaliser($nomResponsable);
        $compte = null === $nomLibre ? $responsable : $this->personnes->reconnaitre($nomLibre);

        return $this->transaction(function (EntityManagerInterface $entityManager) use ($emprunt, $responsable, $lignes, $commentaire, $nomLibre, $compte, $caution): StockRetour {
            // Verrouille le dossier et actualise ses données.
            $entityManager->lock($emprunt, LockMode::PESSIMISTIC_WRITE);
            $entityManager->refresh($emprunt);

            if ($emprunt->getStatutDossier() === 'Clôturé') {
                throw new \LogicException('Impossible d’enregistrer un retour sur un dossier clôturé.');
            }

            if ($lignes === []) {
                throw new \InvalidArgumentException('Un retour doit contenir au moins une ligne.');
            }

            $etatsAutorises = [
                'Bon état',
                'Abîmé réparable',
                'Vendu',
                'Détruit',
                'Perdu',
            ];

            $lignesValidees = [];
            $lignesParId = [];
            $quantitesParLigne = [];

            // Vérification des données et identification des lignes.
            foreach ($lignes as $ligne) {
                if (
                    !isset($ligne['empruntObjet'])
                    || !$ligne['empruntObjet'] instanceof StockEmpruntObjet
                    || !isset($ligne['quantite'])
                    || !is_int($ligne['quantite'])
                    || !isset($ligne['etatReception'])
                    || !is_string($ligne['etatReception'])
                ) {
                    throw new \InvalidArgumentException('Une ligne de retour contient des données invalides.');
                }

                $empruntObjet = $ligne['empruntObjet'];
                $quantite = $ligne['quantite'];
                $etat = $ligne['etatReception'];
                $commentaireLigne = $ligne['commentaire'] ?? null;

                if ($quantite <= 0) {
                    throw new \InvalidArgumentException('La quantité retournée doit être supérieure à zéro.');
                }

                if (!in_array($etat, $etatsAutorises, true)) {
                    throw new \InvalidArgumentException('L’état de réception indiqué n’est pas reconnu.');
                }

                if ($commentaireLigne !== null && !is_string($commentaireLigne)) {
                    throw new \InvalidArgumentException('Le commentaire d’une ligne doit être une chaîne de caractères.');
                }

                $idLigne = $empruntObjet->getId();

                if ($idLigne === null) {
                    throw new \InvalidArgumentException('Une ligne d’emprunt doit être enregistrée en base.');
                }

                $lignesParId[$idLigne] = $empruntObjet;

                $quantitesParLigne[$idLigne] = ($quantitesParLigne[$idLigne] ?? 0) + $quantite;

                $lignesValidees[] = [
                    'empruntObjet' => $empruntObjet,
                    'quantite' => $quantite,
                    'etatReception' => $etat,
                    'commentaire' => null === $commentaireLigne || '' === trim($commentaireLigne) ? null : trim($commentaireLigne),
                ];
            }

            // Vérifie les lignes et identifie les objets concernés.
            $objetsParId = [];

            foreach ($lignesParId as $empruntObjet) {
                if ($empruntObjet->getEmprunt() !== $emprunt) {
                    throw new \InvalidArgumentException('Un objet indiqué ne fait pas partie de ce dossier.');
                }

                $objet = $empruntObjet->getObjet();

                if (!$objet instanceof StockObjet || $objet->getId() === null) {
                    throw new \LogicException('L’objet associé à une ligne d’emprunt est introuvable.');
                }

                $objetsParId[$objet->getId()] = $objet;
            }

            // Verrouille les objets physiques dans un ordre stable.
            ksort($objetsParId, SORT_NUMERIC);

            foreach ($objetsParId as $objet) {
                $entityManager->lock($objet, LockMode::PESSIMISTIC_WRITE);
                $entityManager->refresh($objet);
            }

            // Verrouille toutes les lignes de chaque objet, par identifiant.
            $quantitesEmprunteesParObjet = [];

            foreach ($objetsParId as $idObjet => $objet) {
                $quantitesEmprunteesParObjet[$idObjet] = $this->stockObjetRepository
                    ->getQuantiteEmprunteeVerrouillee($idObjet);
            }

            // Actualise les lignes du dossier, désormais verrouillées.
            foreach ($lignesParId as $empruntObjet) {
                $entityManager->refresh($empruntObjet);

                if ($empruntObjet->getEmprunt() !== $emprunt) {
                    throw new \InvalidArgumentException('Une ligne ne fait pas partie du dossier indiqué.');
                }
            }
            foreach ($quantitesParLigne as $id => $quantiteTotale) {
                if ($quantiteTotale > $lignesParId[$id]->getQuantiteRestante()) {
                    throw new \InvalidArgumentException('La quantité retournée dépasse la quantité encore comptabilisée comme empruntée.');
                }
            }

            // Regroupe toutes les quantités comptabilisées et les
            // régularisations par objet physique.
            $quantitesComptabiliseesParObjet = [];
            $regularisationsParObjet = [];

            foreach ($lignesValidees as $ligne) {
                $idObjet = (int) $ligne['empruntObjet']->getObjet()?->getId();

                $quantitesComptabiliseesParObjet[$idObjet] = ($quantitesComptabiliseesParObjet[$idObjet] ?? 0) + $ligne['quantite'];

                if (in_array($ligne['etatReception'], ['Vendu', 'Détruit', 'Perdu'], true)) {
                    $regularisationsParObjet[$idObjet] = ($regularisationsParObjet[$idObjet] ?? 0) + $ligne['quantite'];
                }
            }

            // Vérifie que le stock physique restant couvrira toujours
            // les quantités encore empruntées dans tous les dossiers.
            foreach ($quantitesComptabiliseesParObjet as $idObjet => $quantiteComptabilisee) {
                $objet = $objetsParId[$idObjet];
                $nombre = $objet->getNombre();

                if ($nombre === null) {
                    throw new \LogicException('Le nombre en stock de cet objet n’est pas renseigné.');
                }

                $quantiteRegularisee = $regularisationsParObjet[$idObjet] ?? 0;

                $quantiteEmprunteeActuelle = $quantitesEmprunteesParObjet[$idObjet];

                $quantiteEmprunteeApres = $quantiteEmprunteeActuelle - $quantiteComptabilisee;

                $nombreApres = $nombre - $quantiteRegularisee;

                if ($quantiteEmprunteeApres < 0 || $nombreApres < 0) {
                    throw new \LogicException('La régularisation dépasse les quantités disponibles.');
                }

                if ($nombreApres < $quantiteEmprunteeApres) {
                    throw new \LogicException('Cette opération rendrait le stock physique inférieur aux quantités encore empruntées dans les autres dossiers.');
                }
            }
            $this->dossiers->appliquerCaution($emprunt, array_intersect_key($caution, ['modePaiementCaution' => true, 'montantRetenu' => true]));

            $dateRetour = new \DateTimeImmutable('today');
            $avant = array_map(static fn (StockObjet $objet): array => $objet->contenu(), $objetsParId);

            $retour = new StockRetour();
            $retour->setDateRetour($dateRetour);
            $retour->setResponsable($compte ?? $responsable);
            $retour->setResponsableNom(null === $compte ? $nomLibre : null);
            $retour->setCommentaire($commentaire);

            // Synchronise les deux côtés de la relation.
            $emprunt->addStockRetour($retour);

            $entityManager->persist($retour);

            foreach ($this->etatsDesFiches($lignesValidees) as $idObjet => $etat) {
                $objetsParId[$idObjet]->setEtat($etat);
            }

            foreach ($lignesValidees as $ligne) {
                /** @var StockEmpruntObjet $empruntObjet */
                $empruntObjet = $ligne['empruntObjet'];

                $quantite = $ligne['quantite'];

                $ligneRetour = new StockRetourObjet();
                $ligneRetour->setEmpruntObjet($empruntObjet);
                $ligneRetour->setQuantite($quantite);
                $ligneRetour->setEtatReception($ligne['etatReception']);
                $ligneRetour->setCommentaire($ligne['commentaire']);

                if ($ligneRetour->estRetourPhysique()) {
                    $empruntObjet->ajouterRetourPhysique($quantite);
                } elseif ($ligneRetour->estRegularisation()) {
                    $objet = $empruntObjet->getObjet() ?? throw new \LogicException('L’objet associé à une ligne d’emprunt est introuvable.');

                    // La quantité régularisée n'est plus empruntée.
                    $empruntObjet->ajouterRegularisation($quantite);

                    // Elle est également retirée du stock physique.
                    $objet->retirerQuantiteRegularisee($quantite);
                }

                $this->commenterFiche($empruntObjet->getObjet(), $dateRetour, $ligne['commentaire']);

                $retour->addStockRetourObjet($ligneRetour);
                $entityManager->persist($ligneRetour);
            }

            foreach ($objetsParId as $idObjet => $objet) {
                if ($avant[$idObjet] !== $objet->contenu()) {
                    $entityManager->persist(new StockHistorique($objet, StockHistorique::MODIFICATION, $responsable));
                }
            }

            // Un litige reste un litige, même si toutes les quantités
            // sont désormais retournées ou régularisées.
            if ($emprunt->isEntierementRestitue()) {
                $emprunt->setDateRetourEffective($dateRetour);

                if ($emprunt->getStatutDossier() !== 'Litige') {
                    $emprunt->setStatutDossier('Clôturé');
                }
            }

            return $retour;
        });
    }

    /**
     * Objets dont tout le stock revient dans un même état. À appeler avant de retirer les unités vendues, détruites ou perdues.
     *
     * @param list<array{empruntObjet: StockEmpruntObjet, quantite: int, etatReception: string, commentaire: string|null}> $lignes
     *
     * @return array<int, string> id de l'objet => état
     */
    private function etatsDesFiches(array $lignes): array
    {
        $quantites = [];
        $stocks = [];
        foreach ($lignes as $ligne) {
            $objet = $ligne['empruntObjet']->getObjet();
            $id = (int) $objet?->getId();
            $stocks[$id] = $objet?->getNombre();
            $quantites[$id][$ligne['etatReception']] = ($quantites[$id][$ligne['etatReception']] ?? 0) + $ligne['quantite'];
        }

        $etats = [];
        foreach ($quantites as $id => $parEtat) {
            if (1 === count($parEtat) && current($parEtat) === $stocks[$id]) {
                $etats[$id] = (string) key($parEtat);
            }
        }

        return $etats;
    }

    /**
     * Les commentaires déjà présents sur la fiche sont gardés : le nouveau s'ajoute à la ligne, après sa date.
     */
    private function commenterFiche(?StockObjet $objet, \DateTimeImmutable $date, ?string $commentaire): void
    {
        if (null !== $commentaire) {
            $ancien = trim((string) $objet?->getCommentaire());
            $objet?->setCommentaire(('' === $ancien ? '' : $ancien . "\n") . $date->format('d/m/Y') . ' : ' . $commentaire);
        }
    }
}
