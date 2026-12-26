<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Repository\StockObjetRepository;
use App\Repository\StockTagRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Création et modification des objets, affectation des tags.
 *
 * - Le numéro d'inventaire est saisi à la main et doit être unique (pas de génération automatique).
 * - Seuls les tags déjà enregistrés ET actifs peuvent être affectés.
 * - La localisation et le rangement d'un objet existant ne se changent PAS ici : ils se changent par un
 *   transfert (StockTransfertService), qui conserve l'historique des mouvements.
 */
final readonly class StockObjetService
{
    use StockTransactionTrait;

    public const FAMILLES = ['LOG', 'OBJ', 'COS', 'DEC'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockObjetRepository $objetRepository,
        private StockTagRepository $tagRepository,
    ) {
    }

    /**
     * @param array<string, mixed> $donnees numero, nom, nature, description, localisation, rangement, sousRangement,
     *                                      etat, proprietaire, nombre, unite, empruntable, commentaire, lastStock
     * @param iterable<int|string> $tagIds  identifiants de tags existants et actifs
     */
    public function creer(array $donnees, iterable $tagIds = []): StockObjet
    {
        $numero = trim((string) ($donnees['numero'] ?? ''));
        if ('' === $numero) {
            throw new \InvalidArgumentException('Le numéro d’inventaire est obligatoire.');
        }

        $this->verifierNumeroLibre($numero, null);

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

        $nombre = $donnees['nombre'] ?? null;
        if (!is_int($nombre) || $nombre < 0) {
            throw new \InvalidArgumentException('La quantité doit être un nombre entier positif ou nul.');
        }

        $objet = new StockObjet();
        $objet->setNumero($numero)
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

        $this->appliquerTags($objet, $tagIds);

        $this->entityManager->persist($objet);
        $this->entityManager->flush();

        return $objet;
    }

    /**
     * Modifie les informations d'un objet (hors localisation et rangement, voir le transfert).
     * Seules les clés présentes dans $donnees sont modifiées.
     *
     * @param array<string, mixed>      $donnees
     * @param iterable<int|string>|null $tagIds  null = ne pas toucher aux tags
     */
    public function modifier(StockObjet $objet, array $donnees, ?iterable $tagIds = null): StockObjet
    {
        if (null === $objet->getId()) {
            throw new \LogicException('L’objet doit être enregistré avant d’être modifié.');
        }

        $this->transaction(function (EntityManagerInterface $em) use ($objet, $donnees, $tagIds): void {
            $em->lock($objet, LockMode::PESSIMISTIC_WRITE);
            $em->refresh($objet);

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
        });

        return $objet;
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
     * Contrôle INFORMATIF de la nomenclature FAMILLE-LOCALISATION-RANGEMENT (exemple LOG-ORAN2-AK002).
     * Ne bloque jamais : renvoie un avertissement à afficher, ou null si le numéro semble conforme.
     */
    public function verifierNomenclature(string $numero, ?StockLocalisation $localisation, ?StockRangement $rangement): ?string
    {
        $numero = trim($numero);
        $famille = strtok($numero, '-');

        if (false === $famille || !in_array($famille, self::FAMILLES, true)) {
            return 'Le numéro devrait commencer par une famille suivie d’un tiret : LOG, OBJ, COS ou DEC.';
        }

        if (null !== $localisation && !str_starts_with($numero, $famille.'-'.$localisation->getCode())) {
            return sprintf('Le numéro devrait contenir le code de la localisation (%s) après la famille.', $localisation->getCode());
        }

        if (null !== $rangement && !str_contains($numero, '-'.$rangement->getCode())) {
            return sprintf('Le numéro devrait se terminer par le code du rangement (%s).', $rangement->getCode());
        }

        return null;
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
            if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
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
