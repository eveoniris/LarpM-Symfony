<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockEmprunt;
use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\StockPanierObjet;
use App\Entity\User;
use App\Repository\StockObjetRepository;
use App\Repository\StockPanierRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Panier d'emprunt : l'emprunteur compose un panier, le valide en remplissant UNE fois les informations du dossier,
 * puis la logistique accepte (création du dossier d'emprunt) ou refuse la demande.
 *
 * Les règles du stock restent celles de StockDossierService : emprunter ne diminue jamais le stock physique,
 * la quantité empruntée ne dépasse pas la quantité disponible.
 */
final readonly class StockPanierService
{
    use StockTransactionTrait;

    public const STATUT_RESTITUE = 'Restitué';

    public const TEXTE_VARIABLE = 'Variable : voir le détail de chaque objet';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockPanierRepository $paniers,
        private StockObjetRepository $objets,
        private StockDossierService $dossiers,
        private StockPersonneService $personnes,
    ) {
    }

    public function panierEnCours(User $utilisateur): StockPanier
    {
        $panier = $this->paniers->trouverEnCours($utilisateur);
        if (null === $panier) {
            $panier = (new StockPanier())->setUtilisateur($utilisateur);
            $this->entityManager->persist($panier);
            $this->entityManager->flush();
        }

        return $panier;
    }

    public function disponible(StockObjet $objet): int
    {
        return max(0, (int) $objet->getNombre() - $this->objets->getQuantiteEmpruntee((int) $objet->getId()));
    }

    /**
     * Quantités déjà demandées par d'autres et pas encore traitées, pour chaque ligne d'un panier ou d'une demande.
     *
     * @return array<int, int> id de la ligne => quantité
     */
    public function demandeesParAutres(StockPanier $panier): array
    {
        $parObjet = $this->objets->getQuantitesDemandees(
            $panier
                ->getLignes()
                ->map(static fn (StockPanierObjet $l): int => (int) $l->getObjet()?->getId())
                ->getValues(),
            $panier,
        );
        $quantites = [];
        foreach ($panier->getLignes() as $ligne) {
            $quantites[(int) $ligne->getId()] = $parObjet[(int) $ligne->getObjet()?->getId()] ?? 0;
        }

        return $quantites;
    }

    /**
     * Ajoute un objet au panier (les quantités s'additionnent si l'objet y est déjà).
     */
    public function ajouter(User $utilisateur, StockObjet $objet, int $quantite): StockPanierObjet
    {
        if ($quantite <= 0) {
            throw new \InvalidArgumentException('La quantité doit être un nombre entier supérieur à zéro.');
        }

        $this->controlerEmpruntable($objet);
        $panier = $this->panierEnCours($utilisateur);

        $ligne = null;
        foreach ($panier->getLignes() as $existante) {
            if ($existante->getObjet()?->getId() === $objet->getId()) {
                $ligne = $existante;
            }
        }

        $total = $quantite + (null === $ligne ? 0 : $ligne->getQuantite());
        $this->controlerQuantite($objet, $total);

        if (null === $ligne) {
            $ligne = (new StockPanierObjet())
                ->setObjet($objet)
                ->setQuantite($total);
            $panier->addLigne($ligne);
            $this->entityManager->persist($ligne);
        } else {
            $ligne->setQuantite($total);
        }

        $this->entityManager->flush();

        return $ligne;
    }

    public function modifierQuantite(User $utilisateur, StockPanierObjet $ligne, int $quantite): void
    {
        $this->verifierProprietaire($utilisateur, $ligne);
        if ($quantite <= 0) {
            throw new \InvalidArgumentException('La quantité doit être un nombre entier supérieur à zéro (pour retirer l’objet, utilisez « Retirer »).');
        }

        $this->controlerQuantite($ligne->getObjet(), $quantite);
        $ligne->setQuantite($quantite);
        $this->entityManager->flush();
    }

    public function retirer(User $utilisateur, StockPanierObjet $ligne): void
    {
        $this->verifierProprietaire($utilisateur, $ligne);
        $ligne->getPanier()?->removeLigne($ligne);
        $this->entityManager->remove($ligne);
        $this->entityManager->flush();
    }

    public function vider(User $utilisateur): void
    {
        $panier = $this->paniers->trouverEnCours($utilisateur);
        if (null === $panier) {
            return;
        }

        foreach ($panier->getLignes()->toArray() as $ligne) {
            $panier->removeLigne($ligne);
            $this->entityManager->remove($ligne);
        }
        $this->entityManager->flush();
    }

    /**
     * Valide le panier : l'emprunteur remplit une seule fois les informations de tout le dossier.
     *
     * @param array{
     *   nomEmprunteur?: mixed, adresse?: mixed, telephone?: mixed, email?: mixed, pieceIdentite?: mixed,
     *   dateRetourPrevue?: mixed, memesRaisonEtLieu?: mixed, raisonEmprunt?: mixed, lieuUtilisation?: mixed,
     *   commentaire?: mixed, lignes?: array<int, array{raison?: mixed, lieu?: mixed}>
     * } $d
     */
    public function demander(User $utilisateur, array $d): StockPanier
    {
        $panier = $this->paniers->trouverEnCours($utilisateur);
        if (null === $panier || $panier->getLignes()->isEmpty()) {
            throw new \InvalidArgumentException('Votre panier est vide.');
        }

        $emprunteur = $this->personnes->emprunteur($this->texte($d['nomEmprunteur'] ?? null), $utilisateur);
        $telephone = $this->texte($d['telephone'] ?? null);
        if (null === $emprunteur) {
            throw new \InvalidArgumentException('Le nom de l’emprunteur est obligatoire.');
        }
        if (null === $telephone) {
            throw new \InvalidArgumentException('Le numéro de téléphone est obligatoire.');
        }
        if (mb_strlen($telephone) > 30) {
            throw new \InvalidArgumentException('Le numéro de téléphone ne peut pas dépasser 30 caractères.');
        }

        $email = $this->texte($d['email'] ?? null);
        if (null !== $email && mb_strlen($email) > 255) {
            throw new \InvalidArgumentException('L’adresse e-mail est trop longue.');
        }
        $piece = $this->texte($d['pieceIdentite'] ?? null);
        if (null !== $piece && mb_strlen($piece) > 100) {
            throw new \InvalidArgumentException('La pièce d’identité ne peut pas dépasser 100 caractères.');
        }

        $retour = $d['dateRetourPrevue'] ?? null;
        if (!$retour instanceof \DateTimeImmutable) {
            throw new \InvalidArgumentException('La date de retour prévue est obligatoire.');
        }
        if ($retour < new \DateTimeImmutable('today')) {
            throw new \InvalidArgumentException('La date de retour prévue ne peut pas être dans le passé.');
        }

        // La case « mêmes raison et lieu » est une vraie valeur oui/non : jamais vide.
        $memes = (bool) ($d['memesRaisonEtLieu'] ?? false);
        $raison = $this->texte($d['raisonEmprunt'] ?? null);
        $lieu = $this->texte($d['lieuUtilisation'] ?? null);

        if ($memes) {
            if (null === $raison) {
                throw new \InvalidArgumentException('La raison de l’emprunt est obligatoire.');
            }
            if (null === $lieu) {
                throw new \InvalidArgumentException('Le lieu d’utilisation est obligatoire.');
            }
        } else {
            foreach ($panier->getLignes() as $ligne) {
                $saisie = $d['lignes'][(int) $ligne->getId()] ?? [];
                $r = $this->texte($saisie['raison'] ?? null);
                $l = $this->texte($saisie['lieu'] ?? null);
                $numero = (string) $ligne->getObjet()?->getNumero();
                if (null === $r) {
                    throw new \InvalidArgumentException(sprintf('La raison de l’emprunt est obligatoire pour l’objet « %s ».', $numero));
                }
                if (null === $l) {
                    throw new \InvalidArgumentException(sprintf('Le lieu d’utilisation est obligatoire pour l’objet « %s ».', $numero));
                }
            }
        }

        foreach ($panier->getLignes() as $ligne) {
            $this->controlerEmpruntable($ligne->getObjet());
            $this->controlerQuantite($ligne->getObjet(), $ligne->getQuantite());
        }

        // Instance du Royaume (territoire, groupe ou groupe transversal) : facultative, ajoutée devant la raison.
        $raisonComplete = $this->avecInstance($raison, $d);

        return $this->transaction(function () use ($panier, $emprunteur, $telephone, $email, $piece, $retour, $memes, $raisonComplete, $lieu, $d): StockPanier {
            $panier
                ->setNomEmprunteur($emprunteur['nom'])
                ->setEmprunteur($emprunteur['compte'])
                ->setAdresse($this->texte($d['adresse'] ?? null))
                ->setTelephone($telephone)
                ->setEmail($email)
                ->setPieceIdentite($piece)
                ->setDateRetourPrevue($retour)
                ->setMemesRaisonEtLieu($memes)
                ->setRaisonEmprunt($memes ? $raisonComplete : null)
                ->setLieuUtilisation($memes ? $lieu : null)
                ->setCommentaire($this->texte($d['commentaire'] ?? null));

            foreach ($panier->getLignes() as $ligne) {
                $saisie = $d['lignes'][(int) $ligne->getId()] ?? [];
                $ligne
                    ->setRaisonEmprunt($memes ? null : $this->avecInstance($this->texte($saisie['raison'] ?? null), $saisie))
                    ->setLieuUtilisation($memes ? null : $this->texte($saisie['lieu'] ?? null));
            }

            $maintenant = new \DateTimeImmutable();
            $panier->setNumeroDemande($this->prochainNumero($maintenant))->setStatut(StockPanier::STATUT_DEMANDE)->setDateDemande($maintenant);

            return $panier;
        });
    }

    /**
     * La logistique accepte la demande : le dossier d'emprunt est créé (statut « En cours »),
     * avec le même numéro que la demande. La personne qui accepte devient responsable de la sortie.
     * Le montant de la caution est obligatoire (0 s'il n'y en a pas) ; le moyen de paiement l'est dès qu'il y a une caution.
     *
     * Le dossier et le passage à « Accepté » forment une seule transaction : l'un n'existe jamais sans l'autre.
     */
    public function accepter(StockPanier $panier, User $logistique, mixed $montantCaution, ?string $modePaiement = null): StockEmprunt
    {
        $caution = $this->dossiers->montant($montantCaution);
        if (null === $caution) {
            throw new \InvalidArgumentException('Indiquez le montant de la caution (0 s’il n’y a pas de caution).');
        }
        $sansCaution = 0.0 === (float) $caution;
        $mode = $sansCaution ? null : $this->texte($modePaiement);
        if (!$sansCaution && null === $mode) {
            throw new \InvalidArgumentException('Indiquez le moyen de paiement de la caution.');
        }

        return $this->transaction(function () use ($panier, $logistique, $caution, $mode): StockEmprunt {
            $this->verrouillerDemande($panier, 'Seule une demande au statut « Demandé » peut être acceptée.');

            $retour = $panier->getDateRetourPrevue();
            if (null !== $retour && $retour < new \DateTimeImmutable('today')) {
                throw new \InvalidArgumentException('La date de retour prévue est déjà dépassée : refusez la demande, l’emprunteur en refera une.');
            }

            $lignes = [];
            $parObjet = [];
            foreach ($panier->getLignes() as $ligne) {
                $lignes[] = ['objet' => $ligne->getObjet(), 'quantite' => $ligne->getQuantite()];
                $parObjet[(int) $ligne->getObjet()?->getId()] = $ligne;
            }

            $memes = $panier->isMemesRaisonEtLieu();
            $emprunt = (new StockEmprunt())->setDateEmprunt(new \DateTimeImmutable('today'));
            $emprunt
                ->setNumeroDossier((string) $panier->getNumeroDemande())
                ->setNomEmprunteur((string) $panier->getNomEmprunteur())
                ->setEmprunteur($panier->getEmprunteur())
                ->setAdresse($panier->getAdresse())
                ->setTelephone((string) $panier->getTelephone())
                ->setEmail($panier->getEmail())
                ->setPieceIdentite($panier->getPieceIdentite())
                ->setRaisonEmprunt($memes ? (string) $panier->getRaisonEmprunt() : self::TEXTE_VARIABLE)
                ->setLieuUtilisation($memes ? (string) $panier->getLieuUtilisation() : self::TEXTE_VARIABLE)
                ->setMemesRaisonEtLieu($memes)
                ->setDateRetourPrevue($retour)
                ->setMontantCaution($caution)
                ->setModePaiementCaution($mode)
                ->setCommentaire($panier->getCommentaire());

            $emprunt = $this->dossiers->creerDossier($emprunt, $logistique, $lignes);

            foreach ($emprunt->getStockEmpruntObjets() as $ligneEmprunt) {
                $source = $parObjet[(int) $ligneEmprunt->getObjet()?->getId()] ?? null;
                if (!$memes && null !== $source) {
                    $ligneEmprunt->setRaisonEmprunt($source->getRaisonEmprunt())->setLieuUtilisation($source->getLieuUtilisation());
                }
            }

            $panier
                ->setStatut(StockPanier::STATUT_ACCEPTE)
                ->setEmprunt($emprunt)
                ->setTraitePar($logistique)
                ->setDateTraitement(new \DateTimeImmutable());

            return $emprunt;
        });
    }

    public function refuser(StockPanier $panier, User $logistique, string $motif): void
    {
        $motif = trim($motif);
        if (mb_strlen($motif) < 3) {
            throw new \InvalidArgumentException('Indiquez le motif du refus (l’emprunteur le verra).');
        }

        $this->transaction(function () use ($panier, $logistique, $motif): void {
            $this->verrouillerDemande($panier, 'Seule une demande au statut « Demandé » peut être refusée.');
            $panier
                ->setStatut(StockPanier::STATUT_REFUSE)
                ->setMotifRefus($motif)
                ->setTraitePar($logistique)
                ->setDateTraitement(new \DateTimeImmutable());
        });
    }

    public function annuler(User $utilisateur, StockPanier $panier): void
    {
        if ($panier->getUtilisateur()?->getId() !== $utilisateur->getId()) {
            throw new \LogicException('Cette demande ne vous appartient pas.');
        }

        $this->transaction(function () use ($panier): void {
            $this->verrouillerDemande($panier, 'Seule une demande en attente peut être annulée.');
            $panier->setStatut(StockPanier::STATUT_ANNULE)->setDateTraitement(new \DateTimeImmutable());
        });
    }

    /**
     * Supprime définitivement une demande envoyée (Demandé, Refusé, Annulé). Une demande acceptée se supprime
     * avec son dossier (voir StockDossierService::supprimer).
     */
    public function supprimer(StockPanier $panier): void
    {
        $this->transaction(static function (EntityManagerInterface $em) use ($panier): void {
            $em->refresh($panier, LockMode::PESSIMISTIC_WRITE);

            if (StockPanier::STATUT_EN_COURS === $panier->getStatut()) {
                throw new \LogicException('Un panier en préparation appartient à son emprunteur : il ne peut pas être supprimé ici.');
            }
            if (null !== $panier->getEmprunt()) {
                throw new \LogicException('Cette demande a été acceptée : supprimez son dossier d’emprunt.');
            }

            $em->remove($panier);
        });
    }

    /**
     * Verrouille la demande et la RELIT en base : si quelqu'un d'autre l'a traitée entre-temps, son statut a changé
     * et l'action est refusée. À appeler dans une transaction, avant toute modification.
     */
    private function verrouillerDemande(StockPanier $panier, string $refus): void
    {
        $this->entityManager->refresh($panier, LockMode::PESSIMISTIC_WRITE);

        if (StockPanier::STATUT_DEMANDE !== $panier->getStatut()) {
            throw new \InvalidArgumentException($refus);
        }
    }

    private function prochainNumero(\DateTimeImmutable $date): string
    {
        $prefixe = 'EMP-' . $date->format('Y-m') . '-';

        return $prefixe . str_pad((string) ($this->paniers->dernierNumeroSequence($prefixe) + 1), 3, '0', STR_PAD_LEFT);
    }

    private function controlerEmpruntable(?StockObjet $objet): void
    {
        $numero = (string) $objet?->getNumero();
        if (null === $objet || true !== $objet->isEmpruntable()) {
            throw new \InvalidArgumentException(sprintf('L’objet « %s » n’est pas empruntable.', $numero));
        }
        if ('Hors stock' === $objet->getStatut()) {
            throw new \InvalidArgumentException(sprintf('L’objet « %s » est hors stock.', $numero));
        }
    }

    private function controlerQuantite(?StockObjet $objet, int $quantite): void
    {
        $disponible = null === $objet ? 0 : $this->disponible($objet);
        if ($quantite > $disponible) {
            throw new \InvalidArgumentException(sprintf('Quantité insuffisante pour « %s » : %d demandé(s), %d disponible(s).', (string) $objet?->getNumero(), $quantite, $disponible));
        }
    }

    private function verifierProprietaire(User $utilisateur, StockPanierObjet $ligne): void
    {
        $panier = $ligne->getPanier();
        if (null === $panier || $panier->getUtilisateur()?->getId() !== $utilisateur->getId() || StockPanier::STATUT_EN_COURS !== $panier->getStatut()) {
            throw new \LogicException('Cette ligne n’appartient pas à votre panier en cours.');
        }
    }

    private function texte(mixed $valeur): ?string
    {
        $valeur = null === $valeur ? null : trim((string) $valeur);

        return '' === $valeur ? null : $valeur;
    }

    /**
     * Statut montré à l'emprunteur : celui de la demande, sauf « Restitué » quand la demande acceptée
     * a donné un dossier dont tous les objets ont été rendus (aucune quantité restante).
     */
    public function statutAffiche(StockPanier $panier): string
    {
        $statut = (string) $panier->getStatut();
        if (StockPanier::STATUT_ACCEPTE !== $statut || null === $panier->getEmprunt()) {
            return $statut;
        }

        $lignes = $panier->getEmprunt()->getStockEmpruntObjets();
        if ($lignes->isEmpty()) {
            return $statut;
        }
        foreach ($lignes as $ligne) {
            if ($ligne->getQuantiteRestante() > 0) {
                return $statut;
            }
        }

        return self::STATUT_RESTITUE;
    }

    /**
     * Menus déroulants « Royaume », « Groupe » et « Groupe transversal » de la raison de l'emprunt, lus dans
     * les données du jeu (lecture seule) : territoires (onglet Univers), groupes et groupes transversaux (onglet Scénario).
     * Les groupes transversaux secrets n'y sont jamais, pour personne : le choix est ensuite lu par toute la logistique.
     *
     * @return array{royaume: list<string>, groupe: list<string>, transverse: list<string>}
     */
    public function instancesDuRoyaume(): array
    {
        $sources = [
            'royaume' => 'SELECT t.nom AS n FROM ' . \App\Entity\Territoire::class . ' t ORDER BY t.nom ASC',
            'groupe' => 'SELECT g.nom AS n FROM ' . \App\Entity\Groupe::class . ' g ORDER BY g.nom ASC',
            'transverse' => 'SELECT s.label AS n FROM ' . \App\Entity\SecondaryGroup::class . ' s WHERE s.secret = false OR s.secret IS NULL ORDER BY s.label ASC',
        ];
        $resultat = ['royaume' => [], 'groupe' => [], 'transverse' => []];
        foreach ($sources as $cle => $dql) {
            try {
                $noms = [];
                foreach ($this->entityManager->createQuery($dql)->getScalarResult() as $ligne) {
                    $nom = trim((string) $ligne['n']);
                    if ('' !== $nom) {
                        $noms[$nom] = $nom;
                    }
                }
                $resultat[$cle] = array_values($noms);
            } catch (\Throwable) {
                // Données du jeu indisponibles : le menu reste simplement vide.
            }
        }

        return $resultat;
    }

    /**
     * Ajoute devant la raison les choix faits dans les trois menus : « [Royaume : X | Groupe : Y | Groupe transversal : Z] ».
     *
     * @param array<string, mixed> $saisie
     */
    private function avecInstance(?string $raison, array $saisie): ?string
    {
        if (null === $raison) {
            return null;
        }

        $parties = [];
        foreach (['royaume' => 'Royaume', 'groupe' => 'Groupe', 'transverse' => 'Groupe transversal'] as $cle => $titre) {
            $valeur = is_string($saisie[$cle] ?? null) ? trim($saisie[$cle]) : '';
            if ('' === $valeur) {
                continue;
            }
            if (mb_strlen($valeur) > 150) {
                throw new \InvalidArgumentException(sprintf('Le nom choisi dans « %s » est trop long.', $titre));
            }
            $parties[] = $titre . ' : ' . $valeur;
        }

        return [] === $parties ? $raison : '[' . implode(' | ', $parties) . '] ' . $raison;
    }
}
