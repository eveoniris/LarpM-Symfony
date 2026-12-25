<?php

declare(strict_types=1);

namespace App\Entity;

use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'item')]
#[ORM\Index(columns: ['quality_id'], name: 'fk_item_qualite1_idx')]
#[ORM\Index(columns: ['statut_id'], name: 'fk_item_statut1_idx')]
#[ORM\Index(columns: ['objet_id'], name: 'fk_item_objet1_idx')]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'discr', type: 'string')]
#[ORM\DiscriminatorMap(['base' => 'BaseItem', 'extended' => 'Item'])]
abstract class BaseItem
{
    #[Id, Column(type: Types::INTEGER, options: ['unsigned' => true]), GeneratedValue(strategy: 'AUTO')]
    protected ?int $id = null;

    #[Column(type: Types::STRING, length: 45, nullable: true)]
    #[Assert\NotBlank]
    protected ?string $label = '';

    #[Column(type: Types::TEXT, nullable: true)]
    #[Assert\NotBlank]
    protected ?string $description = '';

    #[Column(type: Types::INTEGER)]
    protected int $numero = 0;

    #[Column(type: Types::STRING, length: 2)]
    protected string $identification = '';

    #[Column(type: Types::TEXT, nullable: true)]
    protected ?string $special = '';

    #[Column(type: Types::STRING, length: 45)]
    protected string $couleur;

    #[Column(type: Types::DATETIME_MUTABLE)]
    protected DateTime $date_creation;

    #[Column(type: Types::DATETIME_MUTABLE)]
    protected DateTime $date_update;

    #[Column(type: Types::INTEGER)]
    protected int $quantite = 0;
    #[ORM\ManyToOne(targetEntity: Quality::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'quality_id', referencedColumnName: 'id', nullable: false)]
    protected Quality $quality;
    #[ORM\ManyToOne(targetEntity: Statut::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'statut_id', referencedColumnName: 'id', nullable: true)]
    protected Statut $statut;
    #[ORM\ManyToOne(targetEntity: Objet::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'objet_id', referencedColumnName: 'id', nullable: false)]
    protected Objet $objet;
    /** @var Collection<int, Groupe> */
    #[ORM\ManyToMany(targetEntity: Groupe::class, mappedBy: 'items')]
    protected Collection $groupes;
    /** @var Collection<int, Personnage> */
    #[ORM\ManyToMany(targetEntity: Personnage::class, mappedBy: 'items')]
    protected Collection $personnages;
    /** @var Collection<int, QrCodeScanLog> */
    #[ORM\OneToMany(mappedBy: 'item', targetEntity: QrCodeScanLog::class)]
    private Collection $qrCodeScanLogs;
    #[Column(type: Types::TEXT, nullable: true)]
    private ?string $description_secrete = null;

    #[Column(type: Types::TEXT, nullable: true)]
    private ?string $description_scenariste = null;

    public function __construct()
    {
        $this->groupes = new ArrayCollection();
        $this->personnages = new ArrayCollection();
        $this->qrCodeScanLogs = new ArrayCollection();
    }

    /**
     * Get the value of id.
     */
    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * Set the value of id.
     */
    public function setId(int $id): static
    {
        $this->id = $id;

        return $this;
    }

    /**
     * Get the value of label.
     */
    public function getLabel(): string
    {
        return $this->label ?? '';
    }

    /**
     * Set the value of label.
     */
    public function setLabel(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Get the value of description.
     */
    public function getDescription(): string
    {
        return $this->description ?? '';
    }

    /**
     * Set the value of description.
     */
    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Get the value of numero.
     */
    public function getNumero(): int
    {
        return $this->numero;
    }

    /**
     * Set the value of numero.
     */
    public function setNumero(int $numero): static
    {
        $this->numero = $numero;

        return $this;
    }

    /**
     * Get the value of identification.
     */
    public function getIdentification(): string
    {
        return $this->identification;
    }

    /**
     * Set the value of identification.
     */
    public function setIdentification(string $identification): static
    {
        $this->identification = $identification;

        return $this;
    }

    /**
     * Get the value of special.
     */
    public function getSpecial(): string
    {
        return $this->special ?? '';
    }

    /**
     * Set the value of special.
     */
    public function setSpecial(?string $special): static
    {
        $this->special = $special;

        return $this;
    }

    /**
     * Get the value of couleur.
     */
    public function getCouleur(): string
    {
        return $this->couleur ?? '';
    }

    /**
     * Set the value of couleur.
     */
    public function setCouleur(string $couleur): static
    {
        $this->couleur = $couleur;

        return $this;
    }

    /**
     * Get the value of date_creation.
     */
    public function getDateCreation(): DateTime
    {
        return $this->date_creation;
    }

    /**
     * Set the value of date_creation.
     *
     * @param DateTime $date_creation
     */
    public function setDateCreation($date_creation): static
    {
        $this->date_creation = $date_creation;

        return $this;
    }

    /**
     * Get the value of date_update.
     */
    public function getDateUpdate(): DateTime
    {
        return $this->date_update;
    }

    /**
     * Set the value of date_update.
     *
     * @param DateTime $date_update
     */
    public function setDateUpdate($date_update): static
    {
        $this->date_update = $date_update;

        return $this;
    }

    /**
     * Get the value of quantite.
     */
    public function getQuantite(): int
    {
        return $this->quantite;
    }

    /**
     * Set the value of quantite.
     */
    public function setQuantite(int $quantite): static
    {
        $this->quantite = $quantite;

        return $this;
    }

    /**
     * Get Quality entity (many to one).
     */
    public function getQuality(): Quality
    {
        return $this->quality;
    }

    /**
     * Set Quality entity (many to one).
     */
    public function setQuality(?Quality $quality = null): static
    {
        $this->quality = $quality;

        return $this;
    }

    /**
     * Get Statut entity (many to one).
     */
    public function getStatut(): Statut
    {
        return $this->statut;
    }

    /**
     * Set Statut entity (many to one).
     */
    public function setStatut(?Statut $statut = null): static
    {
        $this->statut = $statut;

        return $this;
    }

    /**
     * Get Objet entity (many to one).
     */
    public function getObjet(): Objet
    {
        return $this->objet;
    }

    /**
     * Set Objet entity (many to one).
     */
    public function setObjet(?Objet $objet = null): static
    {
        $this->objet = $objet;

        return $this;
    }

    /**
     * Add Groupe entity to collection.
     */
    public function addGroupe(Groupe $groupe): static
    {
        $this->groupes[] = $groupe;

        return $this;
    }

    /**
     * Remove Groupe entity from collection.
     */
    public function removeGroupe(Groupe $groupe): static
    {
        $this->groupes->removeElement($groupe);

        return $this;
    }

    /**
     * Get Groupe entity collection.
     *
     * @return Collection<int, Groupe>
     */
    public function getGroupes(): Collection
    {
        return $this->groupes;
    }

    /**
     * Add Personnage entity to collection.
     */
    public function addPersonnage(Personnage $personnage): static
    {
        $this->personnages[] = $personnage;

        return $this;
    }

    /**
     * Remove Personnage entity from collection.
     */
    public function removePersonnage(Personnage $personnage): static
    {
        $this->personnages->removeElement($personnage);

        return $this;
    }

    /**
     * Get Personnage entity collection.
     *
     * @return Collection<int, Personnage>
     */
    public function getPersonnages(): Collection
    {
        return $this->personnages;
    }

    /* public function __sleep()
     * {
     * return ['id', 'label', 'description', 'numero', 'identification', 'quality_id', 'special', 'couleur', 'date_creation', 'date_update', 'statut_id', 'objet_id', 'quantite'];
     * } */

    public function getDescriptionSecrete(): ?string
    {
        return $this->description_secrete;
    }

    public function setDescriptionSecrete(?string $description_secrete): static
    {
        $this->description_secrete = $description_secrete;

        return $this;
    }

    public function getDescriptionScenariste(): ?string
    {
        return $this->description_scenariste;
    }

    public function setDescriptionScenariste(?string $description_scenariste): static
    {
        $this->description_scenariste = $description_scenariste;

        return $this;
    }

    /** @return Collection<int, QrCodeScanLog> */
    public function getQrCodeScanLogs(): Collection
    {
        return $this->qrCodeScanLogs;
    }

    public function addQrCodeScanLog(QrCodeScanLog $qrCodeScanLog): static
    {
        if (!$this->qrCodeScanLogs->contains($qrCodeScanLog)) {
            $this->qrCodeScanLogs->add($qrCodeScanLog);
            /* @phpstan-ignore argument.type */
            $qrCodeScanLog->setItem($this);
        }

        return $this;
    }

    public function removeQrCodeScanLog(QrCodeScanLog $qrCodeScanLog): static
    {
        if ($this->qrCodeScanLogs->removeElement($qrCodeScanLog)) {
            // set the owning side to null (unless already changed)
            if ($qrCodeScanLog->getItem() === $this) {
                $qrCodeScanLog->setItem(null);
            }
        }

        return $this;
    }
}
