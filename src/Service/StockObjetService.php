<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockHistorique;
use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\User;
use App\Repository\StockObjetRepository;
use App\Repository\StockTagRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Création et modification des objets, affectation des tags.
 *
 * - Le numéro d'inventaire est unique. Laissé vide à la création, il est attribué : voir prochainNumero().
 * - Seuls les tags déjà enregistrés ET actifs peuvent être affectés.
 * - La localisation et le rangement d'un objet existant ne se changent PAS ici : ils se changent par un
 *   transfert (StockTransfertService), qui conserve l'historique des mouvements.
 */
final readonly class StockObjetService
{
    use StockTransactionTrait;

    /** Première partie du numéro d'inventaire, et ce qu'elle désigne. */
    public const array FAMILLES = [
        'LOG' => 'Logistique — tous les éléments, principalement HRP, qui permettent la logistique ; certains objets, comme les tentes, peuvent être de la logistique mais RP',
        'OBJ' => 'Objets — tous les objets, principalement dans le container 3',
        'COS' => 'Costumes et accessoires — pouvoir faire une silhouette complète',
        'DEC' => 'Décoration — tous les gros décors, principalement dans le container 2 et l’Orangerie 2',
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockObjetRepository $objetRepository,
        private StockTagRepository $tagRepository,
        private StockPersonneService $personnes,
        private Security $securite,
    ) {
    }

    /**
     * @param array<string, mixed> $donnees numero (ou famille, pour un numéro attribué automatiquement), nom, nature, description, localisation, rangement, sousRangement,
     *                                      etat, proprietaire, nombre, unite, empruntable, commentaire, lastStock,
     *                                      et les informations facultatives (voir appliquerComplements)
     * @param iterable<int|string> $tagIds  identifiants de tags existants et actifs
     */
    public function creer(array $donnees, iterable $tagIds = []): StockObjet
    {
        $localisation = $donnees['localisation'] ?? null;
        if (!$localisation instanceof StockLocalisation || null === $localisation->getId()) {
            throw new \InvalidArgumentException('La localisation est obligatoire.');
        }

        if (true !== $localisation->isActif()) {
            throw new \InvalidArgumentException('La localisation choisie est inactive.');
        }

        $rangement = $donnees['rangement'] ?? null;
        if (null !== $rangement) {
            if (!$rangement instanceof StockRangement) {
                throw new \InvalidArgumentException('Le rangement indiqué est invalide.');
            }

            if (true !== $rangement->isActif()) {
                throw new \InvalidArgumentException('Le rangement choisi est inactif.');
            }
        }

        $numero = trim((string) ($donnees['numero'] ?? ''));
        if ('' === $numero && isset($donnees['famille'])) {
            $numero = $this->prochainNumero((string) $donnees['famille'], $localisation, $rangement);
        }

        $this->verifierNumeroLibre($numero, null);

        $nombre = $donnees['nombre'] ?? null;
        if (!is_int($nombre) || $nombre < 0) {
            throw new \InvalidArgumentException('La quantité doit être un nombre entier positif ou nul.');
        }

        $objet = new StockObjet();
        $objet
            ->setNumero($numero)
            ->setNom(trim((string) ($donnees['nom'] ?? '')))
            ->setNature((string) ($donnees['nature'] ?? ''))
            ->setDescription($this->nettoyer($donnees['description'] ?? null))
            ->setLocalisation($localisation)
            ->setRangement($rangement)
            ->setSousRangement($this->nettoyer($donnees['sousRangement'] ?? null))
            ->setStatut('En stock')
            ->setEtat((string) ($donnees['etat'] ?? ''))
            ->setCommentaire($this->nettoyer($donnees['commentaire'] ?? null))
            ->setProprietaire(trim((string) ($donnees['proprietaire'] ?? '')))
            ->setNombre($nombre)
            ->setUnite((string) ($donnees['unite'] ?? ''))
            ->setEmpruntable((bool) ($donnees['empruntable'] ?? false))
            ->setLastStock($donnees['lastStock'] ?? null);
        $this->appliquerComplements($objet, $donnees);

        $this->appliquerTags($objet, $tagIds);

        $this->entityManager->persist($objet);
        $this->entityManager->persist(new StockHistorique($objet, StockHistorique::CREATION, $this->utilisateurConnecte()));
        $this->entityManager->flush();

        return $objet;
    }

    /**
     * Modifie les informations d'un objet (hors localisation et rangement, voir le transfert).
     * Seules les clés présentes dans $donnees sont modifiées. L'historique garde une trace si quelque chose a changé.
     *
     * @param array<string, mixed>      $donnees
     * @param iterable<int|string>|null $tagIds  null = ne pas toucher aux tags
     * @param bool                      $fichierChange la photo ou la facture change en même temps (voir StockPhotoService et StockFactureService)
     */
    public function modifier(StockObjet $objet, array $donnees, ?iterable $tagIds = null, bool $fichierChange = false): StockObjet
    {
        if (null === $objet->getId()) {
            throw new \LogicException('L’objet doit être enregistré avant d’être modifié.');
        }

        $this->transaction(function (EntityManagerInterface $em) use ($objet, $donnees, $tagIds, $fichierChange): void {
            $em->lock($objet, LockMode::PESSIMISTIC_WRITE);
            $em->refresh($objet);
            $avant = $objet->contenu();

            $empruntee = $this->objetRepository->getQuantiteEmprunteeVerrouillee((int) $objet->getId());

            if (array_key_exists('numero', $donnees)) {
                $numero = trim((string) $donnees['numero']);
                if ($numero !== $objet->getNumero()) {
                    $this->verifierNumeroLibre($numero, $objet);
                    $objet->setNumero($numero);
                }
            }

            if (array_key_exists('nom', $donnees)) {
                $objet->setNom(trim((string) $donnees['nom']));
            }

            if (array_key_exists('nature', $donnees)) {
                $objet->setNature((string) $donnees['nature']);
            }

            if (array_key_exists('description', $donnees)) {
                $objet->setDescription($this->nettoyer($donnees['description']));
            }

            if (array_key_exists('sousRangement', $donnees)) {
                $objet->setSousRangement($this->nettoyer($donnees['sousRangement']));
            }

            if (array_key_exists('etat', $donnees)) {
                $objet->setEtat((string) $donnees['etat']);
            }

            if (array_key_exists('proprietaire', $donnees)) {
                $objet->setProprietaire(trim((string) $donnees['proprietaire']));
            }

            if (array_key_exists('unite', $donnees)) {
                $objet->setUnite((string) $donnees['unite']);
            }

            if (array_key_exists('empruntable', $donnees)) {
                $objet->setEmpruntable((bool) $donnees['empruntable']);
            }

            if (array_key_exists('commentaire', $donnees)) {
                $objet->setCommentaire($this->nettoyer($donnees['commentaire']));
            }

            if (array_key_exists('lastStock', $donnees)) {
                $objet->setLastStock($donnees['lastStock']);
            }

            $this->appliquerComplements($objet, $donnees);

            $ancienStatut = $objet->getStatut();

            if (array_key_exists('nombre', $donnees)) {
                $nombre = $donnees['nombre'];
                if (!is_int($nombre) || $nombre < 0) {
                    throw new \InvalidArgumentException('La quantité doit être un nombre entier positif ou nul.');
                }

                if ($nombre < $empruntee) {
                    throw new \InvalidArgumentException(sprintf('La quantité ne peut pas être inférieure à la quantité actuellement empruntée (%d).', $empruntee));
                }

                if ($nombre !== $objet->getNombre()) {
                    $objet->setNombre($nombre);
                }
            }

            if (array_key_exists('statut', $donnees) && $donnees['statut'] !== $ancienStatut && $donnees['statut'] !== $objet->getStatut()) {
                if ('Hors stock' === $donnees['statut'] && $empruntee > 0) {
                    throw new \InvalidArgumentException('Impossible de mettre cet objet hors stock tant que des exemplaires sont empruntés.');
                }

                $objet->setStatut((string) $donnees['statut']);
            }

            if (0 === $objet->getNombre() && 'Hors stock' !== $objet->getStatut()) {
                throw new \InvalidArgumentException('Une quantité nulle impose le statut « Hors stock ».');
            }

            if (null !== $tagIds) {
                $this->appliquerTags($objet, $tagIds);
            }

            if ($fichierChange || $avant !== $objet->contenu()) {
                $em->persist(new StockHistorique($objet, StockHistorique::MODIFICATION, $this->utilisateurConnecte()));
            }
        });

        return $objet;
    }

    private function utilisateurConnecte(): ?User
    {
        $utilisateur = $this->securite->getUser();

        return $utilisateur instanceof User ? $utilisateur : null;
    }

    /**
     * Remplace les tags d'un objet par ceux indiqués. Refuse tout tag inexistant ou inactif.
     *
     * @param iterable<int|string> $tagIds
     */
    public function affecterTags(StockObjet $objet, iterable $tagIds): void
    {
        $this->transaction(function (EntityManagerInterface $em) use ($objet, $tagIds): void {
            $em->lock($objet, LockMode::PESSIMISTIC_WRITE);
            $this->appliquerTags($objet, $tagIds);
        });
    }

    /**
     * Prochain numéro libre, au format FAMILLE-LOCALISATION-RANGEMENT suivi d'un compteur à trois chiffres
     * (exemple : LOG-ORAN2-AK002 si LOG-ORAN2-AK001 est le dernier). Sans rangement : LOG-ORAN2-001.
     * Le compteur suit le plus grand numéro déjà utilisé : il ne reprend jamais un trou.
     */
    public function prochainNumero(string $famille, StockLocalisation $localisation, ?StockRangement $rangement): string
    {
        if (!isset(self::FAMILLES[$famille])) {
            throw new \InvalidArgumentException('Choisissez le type d’objet : LOG, OBJ, COS ou DEC.');
        }

        if (null !== $rangement && $rangement->getLocalisation()?->getId() !== $localisation->getId()) {
            throw new \InvalidArgumentException('Ce rangement n’est pas dans la localisation choisie.');
        }

        $debut = $famille . '-' . $localisation->getCode() . '-' . $rangement?->getCode();

        return $debut . sprintf('%03d', $this->objetRepository->dernierCompteur($debut) + 1);
    }

    /**
     * Contrôle INFORMATIF de la nomenclature FAMILLE-LOCALISATION-RANGEMENT (exemple LOG-ORAN2-AK002).
     * Ne bloque jamais : renvoie un avertissement à afficher, ou null si le numéro semble conforme.
     */
    public function verifierNomenclature(string $numero, ?StockLocalisation $localisation, ?StockRangement $rangement): ?string
    {
        $numero = trim($numero);
        $famille = strtok($numero, '-');

        if (false === $famille || !isset(self::FAMILLES[$famille])) {
            return 'Le numéro devrait commencer par une famille suivie d’un tiret : LOG, OBJ, COS ou DEC.';
        }

        if (null !== $localisation && !str_starts_with($numero, $famille . '-' . $localisation->getCode())) {
            return sprintf('Le numéro devrait contenir le code de la localisation (%s) après la famille.', $localisation->getCode());
        }

        if (null !== $rangement && !str_contains($numero, '-' . $rangement->getCode())) {
            return sprintf('Le numéro devrait se terminer par le code du rangement (%s).', $rangement->getCode());
        }

        return null;
    }

    /**
     * Caractéristiques et achat : tout est facultatif, seules les clés présentes sont modifiées.
     * largeur, longueur, hauteur (cm), masse (kg), couleur, dateAchat, typeAchat, dureeGarantie (mois), prixAchat,
     * responsableAchat (nom libre).
     *
     * @param array<string, mixed> $donnees
     */
    private function appliquerComplements(StockObjet $objet, array $donnees): void
    {
        $modificateurs = [
            'largeur' => $objet->setLargeur(...),
            'longueur' => $objet->setLongueur(...),
            'hauteur' => $objet->setHauteur(...),
            'masse' => $objet->setMasse(...),
            'couleur' => $objet->setCouleur(...),
            'dateAchat' => $objet->setDateAchat(...),
            'typeAchat' => $objet->setTypeAchat(...),
            'dureeGarantie' => $objet->setDureeGarantie(...),
            'prixAchat' => $objet->setPrixAchat(...),
        ];
        foreach ($modificateurs as $cle => $modifier) {
            if (array_key_exists($cle, $donnees)) {
                $modifier($donnees[$cle]);
            }
        }

        if (!array_key_exists('responsableAchat', $donnees)) {
            return;
        }

        $nom = $this->personnes->normaliser($donnees['responsableAchat']);
        $actuel = $objet->getResponsableAchat();
        if (null !== $actuel && StockPersonneService::nom($actuel) === $nom) {
            return;
        }

        $compte = null === $nom ? null : $this->personnes->reconnaitre($nom);
        $objet->setResponsableAchat($compte, $nom);
    }

    private function verifierNumeroLibre(string $numero, ?StockObjet $courant): void
    {
        if ('' === $numero) {
            throw new \InvalidArgumentException('Le numéro d’inventaire est obligatoire.');
        }

        $existant = $this->objetRepository->findOneBy(['numero' => $numero]);
        if (null !== $existant && $existant->getId() !== $courant?->getId()) {
            throw new \InvalidArgumentException(sprintf('Le numéro « %s » est déjà utilisé par un autre objet.', $numero));
        }
    }

    /**
     * @param iterable<int|string> $tagIds
     */
    private function appliquerTags(StockObjet $objet, iterable $tagIds): void
    {
        $ids = [];
        foreach ($tagIds as $id) {
            if (!is_int($id) && !ctype_digit($id)) {
                throw new \InvalidArgumentException('Identifiant de tag invalide.');
            }

            $ids[(int) $id] = (int) $id;
        }

        $tags = [];
        if ([] !== $ids) {
            foreach ($this->tagRepository->findBy(['id' => array_values($ids)]) as $tag) {
                $tags[(int) $tag->getId()] = $tag;
            }
        }

        foreach ($ids as $id) {
            if (!isset($tags[$id])) {
                throw new \InvalidArgumentException('Ce tag n’existe pas : seuls les tags créés au préalable dans la gestion des tags peuvent être utilisés.');
            }

            if (!$objet->getTags()->contains($tags[$id]) && true !== $tags[$id]->isActif()) {
                throw new \InvalidArgumentException(sprintf('Le tag « %s » est inactif : il ne peut pas être affecté.', $tags[$id]->getNom()));
            }
        }

        foreach ($objet->getTags()->toArray() as $tagActuel) {
            if (!isset($ids[(int) $tagActuel->getId()])) {
                $objet->removeTag($tagActuel);
            }
        }

        foreach ($tags as $tag) {
            $objet->addTag($tag);
        }
    }

    private function nettoyer(mixed $texte): ?string
    {
        if (null === $texte) {
            return null;
        }

        $texte = trim((string) $texte);

        return '' === $texte ? null : $texte;
    }
}
