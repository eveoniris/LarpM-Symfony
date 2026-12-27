<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockEmprunt;
use App\Entity\StockEmpruntObjet;
use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Twig\StockExtension;
use App\Entity\User;
use App\Repository\StockEmpruntRepository;
use App\Repository\StockObjetRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gestion des dossiers d'emprunt autour de StockEmpruntService (création) et StockRetourService (retours) :
 * création avec contrôles préalables, ajout d'objets, modification (coordonnées, caution, statut).
 *
 * Ordre de verrouillage (identique aux autres services) : dossier, puis objets triés par identifiant,
 * puis lignes d'emprunt de chaque objet.
 */
final readonly class StockDossierService
{
    use StockTransactionTrait;

    public const STATUTS_MODIFIABLES = ['En cours', 'En retard', 'Litige', 'Clôturé'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockObjetRepository $objetRepository,
        private StockEmpruntRepository $empruntRepository,
        private StockEmpruntService $empruntService,
    ) {
    }

    /**
     * Transforme des saisies « numéro d'objet + quantité » en lignes utilisables par les services.
     * Les lignes entièrement vides sont ignorées.
     *
     * @param list<array{numero?: mixed, quantite?: mixed}> $saisies
     *
     * @return list<array{objet: StockObjet, quantite: int}>
     */
    public function lignesDepuisNumeros(array $saisies): array
    {
        $lignes = [];

        foreach ($saisies as $saisie) {
            $numero = trim((string) ($saisie['numero'] ?? ''));
            $quantite = $saisie['quantite'] ?? null;

            if ('' === $numero && (null === $quantite || '' === $quantite)) {
                continue;
            }

            if ('' === $numero) {
                throw new \InvalidArgumentException('Une quantité est renseignée sans numéro d’objet.');
            }

            if (!is_numeric($quantite) || (float) $quantite !== (float) (int) $quantite || (int) $quantite <= 0) {
                throw new \InvalidArgumentException(sprintf('La quantité de l’objet « %s » doit être un nombre entier supérieur à zéro.', $numero));
            }

            $objet = $this->objetRepository->findOneBy(['numero' => $numero]);
            if (!$objet instanceof StockObjet) {
                throw new \InvalidArgumentException(sprintf('Aucun objet ne porte le numéro « %s ».', $numero));
            }

            $lignes[] = ['objet' => $objet, 'quantite' => (int) $quantite];
        }

        return $lignes;
    }

    /**
     * Crée un dossier d'emprunt avec ses lignes (contrôles préalables, puis StockEmpruntService).
     *
     * @param list<array<string, mixed>> $lignes (objet, quantite)
     */
    public function creerDossier(StockEmprunt $emprunt, User $responsable, array $lignes): StockEmprunt
    {
        $numero = trim((string) $emprunt->getNumeroDossier());
        if ('' === $numero) {
            throw new \InvalidArgumentException('Le numéro de dossier est obligatoire.');
        }

        if (null !== $this->empruntRepository->findOneByNumeroDossier($numero)) {
            throw new \InvalidArgumentException(sprintf('Le numéro de dossier « %s » est déjà utilisé.', $numero));
        }

        if ([] === $lignes) {
            throw new \InvalidArgumentException('Un dossier d’emprunt doit contenir au moins un objet.');
        }

        [$objets, $quantites] = $this->regrouper($lignes);
        $this->controlerDisponibilites($objets, $quantites, null);

        return $this->empruntService->creerEmprunt($emprunt, $responsable, $lignes);
    }

    /**
     * Ajoute des objets à un dossier non clôturé. Un objet déjà présent voit sa quantité augmentée
     * (un objet n'apparaît qu'une fois par dossier).
     *
     * @param list<array<string, mixed>> $lignes (objet, quantite)
     */
    public function ajouterLignes(StockEmprunt $emprunt, array $lignes): void
    {
        if (null === $emprunt->getId()) {
            throw new \LogicException('Le dossier doit être enregistré avant d’y ajouter des objets.');
        }

        if ([] === $lignes) {
            throw new \InvalidArgumentException('Indiquez au moins un objet à ajouter.');
        }

        if ('Clôturé' === $emprunt->getStatutDossier()) {
            throw new \LogicException('Impossible d’ajouter des objets à un dossier clôturé.');
        }

        [$objets, $quantites] = $this->regrouper($lignes);
        $this->controlerDisponibilites($objets, $quantites, null);

        $this->transaction(function (EntityManagerInterface $em) use ($emprunt, $objets, $quantites): void {
            $em->lock($emprunt, LockMode::PESSIMISTIC_WRITE);
            $em->refresh($emprunt);

            if ('Clôturé' === $emprunt->getStatutDossier()) {
                throw new \LogicException('Impossible d’ajouter des objets à un dossier clôturé.');
            }

            ksort($objets, SORT_NUMERIC);
            foreach ($objets as $objet) {
                $em->lock($objet, LockMode::PESSIMISTIC_WRITE);
                $em->refresh($objet);
            }

            $empruntees = [];
            foreach ($objets as $id => $objet) {
                $empruntees[$id] = $this->objetRepository->getQuantiteEmprunteeVerrouillee($id);
            }

            $this->controlerDisponibilites($objets, $quantites, $empruntees);

            foreach ($objets as $id => $objet) {
                $existante = null;
                foreach ($emprunt->getStockEmpruntObjets() as $ligne) {
                    if ($ligne->getObjet()?->getId() === $id) {
                        $existante = $ligne;
                        break;
                    }
                }

                if ($existante instanceof StockEmpruntObjet) {
                    $em->refresh($existante);
                    $existante->setQuantiteEmpruntee((int) $existante->getQuantiteEmpruntee() + $quantites[$id]);

                    continue;
                }

                $ligne = new StockEmpruntObjet();
                $ligne->setQuantiteEmpruntee($quantites[$id]);
                $objet->addStockEmpruntObjet($ligne);
                $emprunt->addStockEmpruntObjet($ligne);
                $em->persist($ligne);
            }
        });
    }

    /**
     * Modifie un dossier : coordonnées, dates, caution, commentaire et statut.
     * Clés acceptées (seules les clés présentes sont modifiées) : adresse, telephone, email, pieceIdentite,
     * raisonEmprunt, lieuUtilisation, dateRetourPrevue, montantCaution, modePaiementCaution, montantRetenu,
     * commentaire, statutDossier.
     * Un dossier clôturé garde son statut (ses coordonnées et sa caution restent modifiables).
     *
     * @param array<string, mixed> $donnees
     */
    public function modifier(StockEmprunt $emprunt, array $donnees): void
    {
        if (null === $emprunt->getId()) {
            throw new \LogicException('Le dossier doit être enregistré avant d’être modifié.');
        }

        $this->transaction(function (EntityManagerInterface $em) use ($emprunt, $donnees): void {
            $em->lock($emprunt, LockMode::PESSIMISTIC_WRITE);
            $em->refresh($emprunt);

            if (array_key_exists('adresse', $donnees)) {
                $emprunt->setAdresse($this->nettoyer($donnees['adresse']));
            }

            if (array_key_exists('telephone', $donnees)) {
                $emprunt->setTelephone(trim((string) $donnees['telephone']));
            }

            if (array_key_exists('email', $donnees)) {
                $emprunt->setEmail($this->nettoyer($donnees['email']));
            }

            if (array_key_exists('pieceIdentite', $donnees)) {
                $emprunt->setPieceIdentite($this->nettoyer($donnees['pieceIdentite']));
            }

            if (array_key_exists('raisonEmprunt', $donnees)) {
                $emprunt->setRaisonEmprunt(trim((string) $donnees['raisonEmprunt']));
            }

            if (array_key_exists('lieuUtilisation', $donnees)) {
                $emprunt->setLieuUtilisation(trim((string) $donnees['lieuUtilisation']));
            }

            if (array_key_exists('dateRetourPrevue', $donnees)) {
                $date = $donnees['dateRetourPrevue'];
                $emprunt->setDateRetourPrevue($date instanceof \DateTimeImmutable ? $date->setTime(0, 0) : null);
            }

            if (array_key_exists('commentaire', $donnees)) {
                $emprunt->setCommentaire($this->nettoyer($donnees['commentaire']));
            }

            if (array_key_exists('modePaiementCaution', $donnees)) {
                $emprunt->setModePaiementCaution($this->nettoyer($donnees['modePaiementCaution']));
            }

            if (array_key_exists('montantCaution', $donnees) || array_key_exists('montantRetenu', $donnees)) {
                $caution = array_key_exists('montantCaution', $donnees) ? $donnees['montantCaution'] : $emprunt->getMontantCaution();
                $retenu = array_key_exists('montantRetenu', $donnees) ? $donnees['montantRetenu'] : $emprunt->getMontantRetenu();

                // Le montant retenu est retiré puis remis pour que les deux montants se contrôlent dans le bon ordre.
                $emprunt->setMontantRetenu(null);
                $emprunt->setMontantCaution($this->montant($caution) ?? '0.00');
                $emprunt->setMontantRetenu($this->montant($retenu));
            }

            if (array_key_exists('statutDossier', $donnees)) {
                $this->changerStatut($emprunt, (string) $donnees['statutDossier']);
            }
        });
    }

    private function changerStatut(StockEmprunt $emprunt, string $statut): void
    {
        $actuel = $emprunt->getStatutDossier();

        if ($statut === $actuel) {
            return;
        }

        if (!in_array($statut, self::STATUTS_MODIFIABLES, true)) {
            throw new \InvalidArgumentException('Le statut du dossier est invalide.');
        }

        if ('Clôturé' === $actuel) {
            throw new \LogicException('Un dossier clôturé ne peut plus changer de statut.');
        }

        // Pour « Clôturé », l'entité refuse s'il reste du matériel à restituer.
        $emprunt->setStatutDossier($statut);

        if ('Clôturé' === $statut && null === $emprunt->getDateRetourEffective()) {
            $emprunt->setDateRetourEffective(new \DateTimeImmutable('today'));
        }
    }

    /**
     * @param list<array<string, mixed>> $lignes (objet, quantite)
     *
     * @return array{0: array<int, StockObjet>, 1: array<int, int>}
     */
    private function regrouper(array $lignes): array
    {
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

            $id = (int) $objet->getId();
            $objets[$id] = $objet;
            $quantites[$id] = ($quantites[$id] ?? 0) + $quantite;
        }

        return [$objets, $quantites];
    }

    /**
     * @param array<int, StockObjet>  $objets
     * @param array<int, int>         $quantites
     * @param array<int, int>|null    $empruntees quantités empruntées déjà lues avec verrou (null = lecture simple)
     */
    private function controlerDisponibilites(array $objets, array $quantites, ?array $empruntees): void
    {
        foreach ($objets as $id => $objet) {
            $nom = (string) $objet->getNumero();

            if (true !== $objet->isEmpruntable()) {
                throw new \InvalidArgumentException(sprintf('L’objet « %s » n’est pas empruntable.', $nom));
            }

            if ('Hors stock' === $objet->getStatut()) {
                throw new \InvalidArgumentException(sprintf('L’objet « %s » est hors stock.', $nom));
            }

            $empruntee = $empruntees[$id] ?? $this->objetRepository->getQuantiteEmpruntee($id);
            $disponible = max(0, (int) $objet->getNombre() - $empruntee);

            if ($quantites[$id] > $disponible) {
                throw new \InvalidArgumentException(sprintf('Quantité insuffisante pour « %s » : %d demandé(s), %d disponible(s).', $nom, $quantites[$id], $disponible));
            }
        }
    }

    private function montant(mixed $valeur): ?string
    {
        if (null === $valeur || '' === $valeur) {
            return null;
        }

        $valeur = str_replace(',', '.', trim((string) $valeur));

        if (!is_numeric($valeur)) {
            throw new \InvalidArgumentException('Les montants doivent être des nombres.');
        }

        return number_format((float) $valeur, 2, '.', '');
    }

    private function nettoyer(mixed $texte): ?string
    {
        if (null === $texte) {
            return null;
        }

        $texte = trim((string) $texte);

        return '' === $texte ? null : $texte;
    }

    /**
     * Utilisateurs proposés comme responsable de sortie, triés par nom affiché.
     *
     * @return array<string, User>
     */
    public function utilisateursPourResponsable(): array
    {
        $liste = [];
        /** @var list<User> $utilisateurs */
        $utilisateurs = $this->entityManager->getRepository(User::class)->findAll();
        foreach ($utilisateurs as $u) {
            $libelle = StockExtension::libelleUtilisateur($u);
            $liste[isset($liste[$libelle]) ? $libelle . ' (n° ' . $u->getId() . ')' : $libelle] = $u;
        }
        uksort($liste, static fn (string $a, string $b): int => strcasecmp($a, $b));

        return $liste;
    }

    /**
     * Noms proposés (autocomplétion) pour le responsable de sortie : les utilisateurs inscrits.
     *
     * @return list<string>
     */
    public function nomsResponsablesPossibles(): array
    {
        return array_map(strval(...), array_keys($this->utilisateursPourResponsable()));
    }

    /**
     * Enregistre la personne présente (ou qui gère) le retrait des objets le jour de la sortie.
     * Le nom est libre : si prénom et nom correspondent à un utilisateur inscrit, c'est son compte qui est
     * retenu ; sinon le nom saisi est conservé tel quel.
     */
    public function changerResponsableSortie(StockEmprunt $emprunt, string $saisie): void
    {
        if (null === $emprunt->getId()) {
            throw new \LogicException('Le dossier doit être enregistré avant d’être modifié.');
        }

        $nom = trim((string) preg_replace('/\s+/u', ' ', $saisie));
        if ('' === $nom) {
            throw new \InvalidArgumentException('Indiquez le prénom et le nom du responsable de sortie.');
        }
        if (mb_strlen($nom) > 150) {
            throw new \InvalidArgumentException('Le nom du responsable de sortie ne peut pas dépasser 150 caractères.');
        }

        $trouve = null;
        foreach ($this->utilisateursPourResponsable() as $libelle => $utilisateur) {
            if (mb_strtolower((string) $libelle) === mb_strtolower($nom)) {
                $trouve = $utilisateur;
                break;
            }
        }

        $this->transaction(function (EntityManagerInterface $em) use ($emprunt, $nom, $trouve): void {
            $em->lock($emprunt, LockMode::PESSIMISTIC_WRITE);
            if (null !== $trouve) {
                $emprunt->setResponsablePretSortie($trouve);
                $emprunt->setResponsableSortieNom(null);
            } else {
                $emprunt->setResponsableSortieNom($nom);
            }
            $em->flush();
        });
    }

    /**
     * Supprime définitivement un dossier, quel que soit son statut, avec ses lignes, ses retours et la demande
     * dont il est issu. Le stock physique n'est pas modifié : les quantités non rendues redeviennent disponibles,
     * les quantités déjà régularisées (vendu, détruit, perdu) restent déduites.
     */
    public function supprimer(StockEmprunt $emprunt): void
    {
        $this->transaction(static function (EntityManagerInterface $em) use ($emprunt): void {
            $em->lock($emprunt, LockMode::PESSIMISTIC_WRITE);

            foreach ($emprunt->getStockRetours()->toArray() as $retour) {
                foreach ($retour->getStockRetourObjets()->toArray() as $ligneRetour) {
                    $em->remove($ligneRetour);
                }
                $em->remove($retour);
            }

            foreach ($emprunt->getStockEmpruntObjets()->toArray() as $ligne) {
                // L'objet ne doit garder en mémoire aucune ligne supprimée.
                $ligne->getObjet()?->getStockEmpruntObjets()->removeElement($ligne);
                $em->remove($ligne);
            }

            foreach ($em->getRepository(StockPanier::class)->findBy(['emprunt' => $emprunt]) as $demande) {
                $em->remove($demande);
            }

            $em->remove($emprunt);
        });
    }
}
