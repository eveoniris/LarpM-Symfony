<?php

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

    /**
     * @var Collection<int, StockTag>
     */
    #[ORM\ManyToMany(
        targetEntity: StockTag::class,
        inversedBy: 'stockObjets'
    )]
    private Collection $tags;

    /**
     * @var Collection<int, StockEmpruntObjet>
     */
    #[ORM\OneToMany(
        targetEntity: StockEmpruntObjet::class,
        mappedBy: 'objet'
    )]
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
            throw new \InvalidArgumentException(
                'Le numéro d’inventaire est obligatoire.'
            );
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
            throw new \InvalidArgumentException(
                'Le nom de l’objet est obligatoire.'
            );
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
            throw new \InvalidArgumentException(
                'La nature doit être HRP, RP ou ODJ.'
            );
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
        StockLocalisation $localisation
    ): static {
        if (
            $this->rangement !== null
            && $localisation !== $this->rangement->getLocalisation()
        ) {
            throw new \InvalidArgumentException(
                'La nouvelle localisation ne correspond pas au rangement actuel de cet objet.'
            );
        }

        $this->localisation = $localisation;

        return $this;
    }

    public function getRangement(): ?StockRangement
    {
        return $this->rangement;
    }

    public function setRangement(
        ?StockRangement $rangement
    ): static {
        if (
            $rangement !== null
            && $this->localisation !== null
            && $rangement->getLocalisation() !== $this->localisation
        ) {
            throw new \InvalidArgumentException(
                'Le rangement sélectionné ne correspond pas à la localisation de cet objet.'
            );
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
            throw new \InvalidArgumentException(
                'Le statut doit être En stock, Emprunté ou Hors stock.'
            );
        }

        if (
            $statut === 'Hors stock'
            && $this->getQuantiteEmpruntee() > 0
        ) {
            throw new \InvalidArgumentException(
                'Impossible de mettre cet objet hors stock tant que des exemplaires sont empruntés.'
            );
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
            throw new \InvalidArgumentException(
                'L’état renseigné n’est pas autorisé.'
            );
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
            throw new \InvalidArgumentException(
                'Le propriétaire est obligatoire.'
            );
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
            throw new \InvalidArgumentException(
                'La quantité à régulariser doit être supérieure à zéro.'
            );
        }

        if ($this->nombre === null || $quantite > $this->nombre) {
            throw new \InvalidArgumentException(
                'La quantité à régulariser dépasse le stock physique.'
            );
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
            throw new \InvalidArgumentException(
                'Le nombre ne peut pas etre negatif.'
            );
        }

        if ($nombre < $this->getQuantiteEmpruntee()) {
            throw new \InvalidArgumentException(
                'Le nombre ne peut pas etre inferieur a la quantite actuellement empruntee.'
            );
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

            $quantiteEmpruntee += max(
                0,
                $empruntee - $retournee - $regularisee
            );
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

        return max(
            0,
            ($this->nombre ?? 0) - $this->getQuantiteEmpruntee()
        );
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
            'Mètre',
        ];

        if (!in_array($unite, $unitesAutorisees, true)) {
            throw new \InvalidArgumentException(
                'L’unité doit être U, Litre, Kg ou Mètre.'
            );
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
        ?\DateTimeImmutable $lastStock
    ): static {
        $this->lastStock = $lastStock;

        return $this;
    }

    public function getCreationDate(): ?\DateTimeImmutable
    {
        return $this->creationDate;
    }

    public function setCreationDate(
        \DateTimeImmutable $creationDate
    ): static {
        $this->creationDate = $creationDate;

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
        StockEmpruntObjet $stockEmpruntObjet
    ): static {
        if (!$this->stockEmpruntObjets->contains($stockEmpruntObjet)) {
            $this->stockEmpruntObjets->add($stockEmpruntObjet);
            $stockEmpruntObjet->setObjet($this);
        }

        return $this;
    }

    public function removeStockEmpruntObjet(
        StockEmpruntObjet $stockEmpruntObjet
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
