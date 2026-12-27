<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StockObjetRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StockObjetRepository::class)]
#[ORM\Table]
#[ORM\UniqueConstraint(name: 'UNIQ_STOCK_OBJET_NUMERO', columns: ['numero'])]
class StockObjet
{
    private const NATURES_AUTORISEES = [
        'HRP',
        'RP',
        'ODJ',
    ];

    private const STATUTS_AUTORISES = [
        'En stock',
        'Emprunté',
        'Hors stock',
    ];

    private const ETATS_AUTORISES = [
        'Bon état',
        'Abîmé réparable',
        'Vendu',
        'Détruit',
        'Perdu',
    ];

    public const array COULEURS = [
        'Noir',
        'Blanc',
        'Gris',
        'Argenté',
        'Doré',
        'Cuivré',
        'Beige',
        'Marron',
        'Bois naturel',
        'Rouge',
        'Bordeaux',
        'Orange',
        'Jaune',
        'Vert',
        'Kaki',
        'Turquoise',
        'Bleu',
        'Violet',
        'Rose',
        'Transparent',
        'Multicolore',
    ];

    public const array TYPES_ACHAT = [
        'Achat neuf' => 'Neuf',
        'Achat d’occasion' => 'Occasion',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 45)]
    private ?string $numero = null;

    #[ORM\Column(length: 100)]
    private ?string $nom = null;

    #[ORM\Column(length: 10)]
    private ?string $nature = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $photo = null;

    #[ORM\ManyToOne(targetEntity: StockLocalisation::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockLocalisation $localisation = null;

    #[ORM\ManyToOne(targetEntity: StockRangement::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?StockRangement $rangement = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $sousRangement = null;

    #[ORM\Column(length: 20)]
    private ?string $statut = null;

    #[ORM\Column(length: 30)]
    private ?string $etat = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaire = null;

    #[ORM\Column(length: 100)]
    private ?string $proprietaire = null;

    #[ORM\Column]
    private ?int $nombre = null;

    #[ORM\Column(length: 20)]
    private ?string $unite = null;

    #[ORM\Column]
    private ?bool $empruntable = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastStock = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $creationDate = null;

    /** Dimensions en centimètres. */
    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 1, nullable: true)]
    private ?string $largeur = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 1, nullable: true)]
    private ?string $longueur = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 1, nullable: true)]
    private ?string $hauteur = null;

    /** Masse en kilogrammes. */
    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 3, nullable: true)]
    private ?string $masse = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $couleur = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateAchat = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $typeAchat = null;

    /** Durée de la garantie, en mois. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $dureeGarantie = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $prixAchat = null;

    /** Responsable de l'achat ou de l'objet, quand son nom correspond à un compte du site. */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $responsableAchat = null;

    /** Sinon, le nom tel qu'il a été saisi. */
    #[ORM\Column(length: 150, nullable: true)]
    private ?string $responsableAchatNom = null;

    /** Nom du fichier de la facture (voir StockFactureService). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $facture = null;

    /**
     * @var Collection<int, StockTag>
     */
    #[ORM\ManyToMany(targetEntity: StockTag::class, inversedBy: 'stockObjets')]
    private Collection $tags;

    /**
     * @var Collection<int, StockEmpruntObjet>
     */
    #[ORM\OneToMany(targetEntity: StockEmpruntObjet::class, mappedBy: 'objet')]
    private Collection $stockEmpruntObjets;

    /**
     * @var Collection<int, StockMouvement>
     */
    #[ORM\OneToMany(targetEntity: StockMouvement::class, mappedBy: 'objetOrigine')]
    private Collection $stockMouvements;

    /**
     * @var Collection<int, StockMouvement>
     */
    #[ORM\OneToMany(targetEntity: StockMouvement::class, mappedBy: 'objetDestination')]
    private Collection $stockMouvementsDestination;

    public function __construct()
    {
        $this->tags = new ArrayCollection();
        $this->stockEmpruntObjets = new ArrayCollection();
        $this->creationDate = new \DateTimeImmutable();
        $this->stockMouvements = new ArrayCollection();
        $this->stockMouvementsDestination = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumero(): ?string
    {
        return $this->numero;
    }

    public function setNumero(string $numero): static
    {
        if (trim($numero) === '') {
            throw new \InvalidArgumentException('Le numéro d’inventaire est obligatoire.');
        }

        // Le numéro est conservé exactement comme il a été saisi.
        // Aucun recalcul ou remplacement automatique.
        $this->numero = $numero;

        return $this;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        if (trim($nom) === '') {
            throw new \InvalidArgumentException('Le nom de l’objet est obligatoire.');
        }

        $this->nom = $nom;

        return $this;
    }

    public function getNature(): ?string
    {
        return $this->nature;
    }

    public function setNature(string $nature): static
    {
        if (!in_array($nature, self::NATURES_AUTORISEES, true)) {
            throw new \InvalidArgumentException('La nature doit être HRP, RP ou ODJ.');
        }

        $this->nature = $nature;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPhoto(): ?string
    {
        return $this->photo;
    }

    public function setPhoto(?string $photo): static
    {
        $this->photo = $photo;

        return $this;
    }

    public function getLocalisation(): ?StockLocalisation
    {
        return $this->localisation;
    }

    public function setLocalisation(
        StockLocalisation $localisation,
    ): static {
        if ($this->rangement !== null && $localisation !== $this->rangement->getLocalisation()) {
            throw new \InvalidArgumentException('La nouvelle localisation ne correspond pas au rangement actuel de cet objet.');
        }

        $this->localisation = $localisation;

        return $this;
    }

    public function getRangement(): ?StockRangement
    {
        return $this->rangement;
    }

    public function setRangement(
        ?StockRangement $rangement,
    ): static {
        if ($rangement !== null && $this->localisation !== null && $rangement->getLocalisation() !== $this->localisation) {
            throw new \InvalidArgumentException('Le rangement sélectionné ne correspond pas à la localisation de cet objet.');
        }

        $this->rangement = $rangement;

        return $this;
    }

    public function getSousRangement(): ?string
    {
        return $this->sousRangement;
    }

    public function setSousRangement(?string $sousRangement): static
    {
        $this->sousRangement = $sousRangement;

        return $this;
    }

    public function getStatut(): ?string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        if (!in_array($statut, self::STATUTS_AUTORISES, true)) {
            throw new \InvalidArgumentException('Le statut doit être En stock, Emprunté ou Hors stock.');
        }

        if ($statut === 'Hors stock' && $this->getQuantiteEmpruntee() > 0) {
            throw new \InvalidArgumentException('Impossible de mettre cet objet hors stock tant que des exemplaires sont empruntés.');
        }

        $this->statut = $statut;

        return $this;
    }

    public function getEtat(): ?string
    {
        return $this->etat;
    }

    public function setEtat(string $etat): static
    {
        if (!in_array($etat, self::ETATS_AUTORISES, true)) {
            throw new \InvalidArgumentException('L’état renseigné n’est pas autorisé.');
        }

        $this->etat = $etat;

        return $this;
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function setCommentaire(?string $commentaire): static
    {
        $this->commentaire = $commentaire;

        return $this;
    }

    public function getProprietaire(): ?string
    {
        return $this->proprietaire;
    }

    public function setProprietaire(string $proprietaire): static
    {
        if (trim($proprietaire) === '') {
            throw new \InvalidArgumentException('Le propriétaire est obligatoire.');
        }

        $this->proprietaire = $proprietaire;

        return $this;
    }

    public function getNombre(): ?int
    {
        return $this->nombre;
    }

    /**
     * Retire du stock physique une quantité faisant l'objet d'une régularisation.
     * La validation des quantités empruntées est effectuée par le service.
     */
    public function retirerQuantiteRegularisee(int $quantite): static
    {
        if ($quantite <= 0) {
            throw new \InvalidArgumentException('La quantité à régulariser doit être supérieure à zéro.');
        }

        if ($this->nombre === null || $quantite > $this->nombre) {
            throw new \InvalidArgumentException('La quantité à régulariser dépasse le stock physique.');
        }

        $this->nombre -= $quantite;

        if ($this->nombre === 0) {
            $this->statut = 'Hors stock';
        }

        return $this;
    }

    public function setNombre(int $nombre): static
    {
        if ($nombre < 0) {
            throw new \InvalidArgumentException('Le nombre ne peut pas etre negatif.');
        }

        if ($nombre < $this->getQuantiteEmpruntee()) {
            throw new \InvalidArgumentException('Le nombre ne peut pas etre inferieur a la quantite actuellement empruntee.');
        }

        $ancienNombre = $this->nombre;
        $this->nombre = $nombre;

        if ($nombre === 0) {
            $this->statut = 'Hors stock';
        } elseif ($ancienNombre === 0) {
            $this->statut = 'En stock';
        }

        return $this;
    }

    /**
     * Calcule la quantité actuellement empruntée
     * en tenant compte des restitutions déjà enregistrées.
     */
    public function getQuantiteEmpruntee(): int
    {
        $quantiteEmpruntee = 0;

        foreach ($this->stockEmpruntObjets as $ligneEmprunt) {
            $empruntee = $ligneEmprunt->getQuantiteEmpruntee() ?? 0;
            $retournee = $ligneEmprunt->getQuantiteRetournee();
            $regularisee = $ligneEmprunt->getQuantiteRegularisee();

            $quantiteEmpruntee += max(0, $empruntee - $retournee - $regularisee);
        }

        return $quantiteEmpruntee;
    }

    /**
     * Calcule la quantité disponible pour un nouvel emprunt.
     */
    public function getQuantiteDisponible(): int
    {
        if ($this->statut === 'Hors stock') {
            return 0;
        }

        return max(0, ($this->nombre ?? 0) - $this->getQuantiteEmpruntee());
    }

    /**
     * Détermine le statut de disponibilité à afficher.
     *
     * Ce statut est calculé et n'est pas enregistré en base.
     */
    public function getStatutDisponibilite(): string
    {
        if ($this->statut === 'Hors stock') {
            return 'Hors stock';
        }

        $empruntee = $this->getQuantiteEmpruntee();
        $disponible = $this->getQuantiteDisponible();

        if ($empruntee === 0) {
            return 'En stock';
        }

        if ($disponible === 0) {
            return 'Emprunté';
        }

        return 'Partiellement emprunté';
    }

    public function getUnite(): ?string
    {
        return $this->unite;
    }

    public function setUnite(string $unite): static
    {
        $unitesAutorisees = [
            'U',
            'Litre',
            'Kg',
            'Centimètre',
        ];

        if (!in_array($unite, $unitesAutorisees, true)) {
            throw new \InvalidArgumentException('L’unité doit être U, Litre, Kg ou Centimètre.');
        }

        $this->unite = $unite;

        return $this;
    }

    public function isEmpruntable(): ?bool
    {
        return $this->empruntable;
    }

    public function setEmpruntable(bool $empruntable): static
    {
        $this->empruntable = $empruntable;

        return $this;
    }

    public function getLastStock(): ?\DateTimeImmutable
    {
        return $this->lastStock;
    }

    public function setLastStock(
        ?\DateTimeImmutable $lastStock,
    ): static {
        $this->lastStock = $lastStock;

        return $this;
    }

    public function getCreationDate(): ?\DateTimeImmutable
    {
        return $this->creationDate;
    }

    public function setCreationDate(
        \DateTimeImmutable $creationDate,
    ): static {
        $this->creationDate = $creationDate;

        return $this;
    }

    private static function nombrePositif(?string $valeur, string $libelle): ?string
    {
        if (null !== $valeur && (!is_numeric($valeur) || (float) $valeur < 0)) {
            throw new \InvalidArgumentException($libelle . ' : indiquez un nombre positif.');
        }

        return $valeur;
    }

    public function getLargeur(): ?string
    {
        return $this->largeur;
    }

    public function setLargeur(?string $largeur): static
    {
        $this->largeur = self::nombrePositif($largeur, 'Largeur');

        return $this;
    }

    public function getLongueur(): ?string
    {
        return $this->longueur;
    }

    public function setLongueur(?string $longueur): static
    {
        $this->longueur = self::nombrePositif($longueur, 'Longueur');

        return $this;
    }

    public function getHauteur(): ?string
    {
        return $this->hauteur;
    }

    public function setHauteur(?string $hauteur): static
    {
        $this->hauteur = self::nombrePositif($hauteur, 'Hauteur');

        return $this;
    }

    public function getMasse(): ?string
    {
        return $this->masse;
    }

    public function setMasse(?string $masse): static
    {
        $this->masse = self::nombrePositif($masse, 'Masse');

        return $this;
    }

    public function getCouleur(): ?string
    {
        return $this->couleur;
    }

    public function setCouleur(?string $couleur): static
    {
        if (null !== $couleur && !in_array($couleur, self::COULEURS, true)) {
            throw new \InvalidArgumentException('Choisissez une couleur de la liste.');
        }

        $this->couleur = $couleur;

        return $this;
    }

    public function getDateAchat(): ?\DateTimeImmutable
    {
        return $this->dateAchat;
    }

    public function setDateAchat(?\DateTimeImmutable $dateAchat): static
    {
        $this->dateAchat = $dateAchat;

        return $this;
    }

    public function getTypeAchat(): ?string
    {
        return $this->typeAchat;
    }

    public function setTypeAchat(?string $typeAchat): static
    {
        if (null !== $typeAchat && !in_array($typeAchat, self::TYPES_ACHAT, true)) {
            throw new \InvalidArgumentException('L’achat est neuf ou d’occasion.');
        }

        $this->typeAchat = $typeAchat;

        return $this;
    }

    public function getDureeGarantie(): ?int
    {
        return $this->dureeGarantie;
    }

    public function setDureeGarantie(?int $dureeGarantie): static
    {
        if (null !== $dureeGarantie && ($dureeGarantie < 0 || $dureeGarantie > 1200)) {
            throw new \InvalidArgumentException('La durée de garantie doit être comprise entre 0 et 1200 mois.');
        }

        $this->dureeGarantie = $dureeGarantie;

        return $this;
    }

    /**
     * Dernier jour de garantie, si la date d'achat et la durée sont connues.
     */
    public function getFinGarantie(): ?\DateTimeImmutable
    {
        if (null === $this->dateAchat || null === $this->dureeGarantie || 0 === $this->dureeGarantie) {
            return null;
        }

        $fin = $this->dateAchat->modify('+' . $this->dureeGarantie . ' months');

        // Acheté un 31 : la garantie finit au dernier jour du mois, pas au début du suivant.
        return $fin->format('d') === $this->dateAchat->format('d') ? $fin : $fin->modify('last day of previous month');
    }

    public function getPrixAchat(): ?string
    {
        return $this->prixAchat;
    }

    public function setPrixAchat(?string $prixAchat): static
    {
        $this->prixAchat = self::nombrePositif($prixAchat, 'Prix d’achat');

        return $this;
    }

    public function getResponsableAchat(): ?User
    {
        return $this->responsableAchat;
    }

    public function getResponsableAchatNom(): ?string
    {
        return $this->responsableAchatNom;
    }

    /**
     * Un compte du site OU un nom libre, jamais les deux.
     */
    public function setResponsableAchat(?User $compte, ?string $nomLibre = null): static
    {
        $this->responsableAchat = $compte;
        $this->responsableAchatNom = null === $compte ? $nomLibre : null;

        return $this;
    }

    public function getFacture(): ?string
    {
        return $this->facture;
    }

    public function setFacture(?string $facture): static
    {
        $this->facture = $facture;

        return $this;
    }

    /**
     * Contenu de la fiche sous une forme comparable, pour savoir si un enregistrement a changé quelque chose.
     * La photo et la facture n'y sont pas : leurs fichiers sont enregistrés à part.
     *
     * @return array<string, mixed>
     */
    public function contenu(): array
    {
        $nombre = static fn (?string $valeur): ?float => null === $valeur ? null : (float) $valeur;
        $tags = $this->tags->map(static fn (StockTag $tag): int => (int) $tag->getId())->getValues();
        sort($tags);

        return [
            'numero' => $this->numero,
            'nom' => $this->nom,
            'nature' => $this->nature,
            'description' => $this->description,
            'sousRangement' => $this->sousRangement,
            'statut' => $this->statut,
            'etat' => $this->etat,
            'commentaire' => $this->commentaire,
            'proprietaire' => $this->proprietaire,
            'nombre' => $this->nombre,
            'unite' => $this->unite,
            'empruntable' => $this->empruntable,
            'lastStock' => $this->lastStock?->format('Y-m-d'),
            'tags' => $tags,
            'largeur' => $nombre($this->largeur),
            'longueur' => $nombre($this->longueur),
            'hauteur' => $nombre($this->hauteur),
            'masse' => $nombre($this->masse),
            'couleur' => $this->couleur,
            'dateAchat' => $this->dateAchat?->format('Y-m-d'),
            'typeAchat' => $this->typeAchat,
            'dureeGarantie' => $this->dureeGarantie,
            'prixAchat' => $nombre($this->prixAchat),
            'responsableAchat' => $this->responsableAchat?->getId(),
            'responsableAchatNom' => $this->responsableAchatNom,
        ];
    }

    /**
     * Recopie les caractéristiques et l'achat d'une autre fiche (transfert partiel).
     */
    public function copierComplements(self $source): static
    {
        $this->largeur = $source->largeur;
        $this->longueur = $source->longueur;
        $this->hauteur = $source->hauteur;
        $this->masse = $source->masse;
        $this->couleur = $source->couleur;
        $this->dateAchat = $source->dateAchat;
        $this->typeAchat = $source->typeAchat;
        $this->dureeGarantie = $source->dureeGarantie;
        $this->prixAchat = $source->prixAchat;
        $this->responsableAchat = $source->responsableAchat;
        $this->responsableAchatNom = $source->responsableAchatNom;
        $this->facture = $source->facture;

        return $this;
    }

    /**
     * @return Collection<int, StockTag>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    public function addTag(StockTag $tag): static
    {
        if (!$this->tags->contains($tag)) {
            $this->tags->add($tag);
        }

        return $this;
    }

    public function removeTag(StockTag $tag): static
    {
        $this->tags->removeElement($tag);

        return $this;
    }

    /**
     * @return Collection<int, StockEmpruntObjet>
     */
    public function getStockEmpruntObjets(): Collection
    {
        return $this->stockEmpruntObjets;
    }

    public function addStockEmpruntObjet(
        StockEmpruntObjet $stockEmpruntObjet,
    ): static {
        if (!$this->stockEmpruntObjets->contains($stockEmpruntObjet)) {
            $this->stockEmpruntObjets->add($stockEmpruntObjet);
            $stockEmpruntObjet->setObjet($this);
        }

        return $this;
    }

    public function removeStockEmpruntObjet(
        StockEmpruntObjet $stockEmpruntObjet,
    ): static {
        // On conserve les lignes d'emprunt pour préserver l'historique.
        return $this;
    }

    /**
     * @return Collection<int, StockMouvement>
     */
    public function getStockMouvements(): Collection
    {
        return $this->stockMouvements;
    }

    public function addStockMouvement(StockMouvement $stockMouvement): static
    {
        if (!$this->stockMouvements->contains($stockMouvement)) {
            $this->stockMouvements->add($stockMouvement);
            $stockMouvement->setObjetOrigine($this);
        }

        return $this;
    }

    public function removeStockMouvement(StockMouvement $stockMouvement): static
    {
        // Les mouvements sont conservés pour préserver l'historique.
        return $this;
    }

    /**
     * @return Collection<int, StockMouvement>
     */
    public function getStockMouvementsDestination(): Collection
    {
        return $this->stockMouvementsDestination;
    }

    public function addStockMouvementsDestination(StockMouvement $stockMouvementsDestination): static
    {
        if (!$this->stockMouvementsDestination->contains($stockMouvementsDestination)) {
            $this->stockMouvementsDestination->add($stockMouvementsDestination);
            $stockMouvementsDestination->setObjetDestination($this);
        }

        return $this;
    }

    public function removeStockMouvementsDestination(StockMouvement $stockMouvementsDestination): static
    {
        // Les mouvements sont conservés pour préserver l'historique.
        return $this;
    }
}
