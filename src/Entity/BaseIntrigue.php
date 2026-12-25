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
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'intrigue')]
#[ORM\Index(columns: ['user_id'], name: 'fk_intrigue_User1_idx')]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'discr', type: 'string')]
#[ORM\DiscriminatorMap(['base' => 'BaseIntrigue', 'extended' => 'Intrigue'])]
abstract class BaseIntrigue
{
    #[Id, Column(type: Types::INTEGER), GeneratedValue(strategy: 'AUTO')]
    protected ?int $id = null;

    #[Assert\NotNull]
    #[Assert\NotBlank]
    #[Column(type: Types::TEXT)]
    protected string $description = '';

    #[Assert\NotNull]
    #[Assert\NotBlank]
    #[Column(type: Types::STRING, length: 45)]
    protected string $titre = '';

    #[Assert\NotNull]
    #[Assert\NotBlank]
    #[Column(type: Types::TEXT)]
    protected string $text = '';

    #[Column(type: Types::TEXT, nullable: true)]
    protected ?string $resolution = null;

    #[Column(type: Types::DATETIME_MUTABLE)]
    protected DateTime $date_creation;

    #[Column(type: Types::DATETIME_MUTABLE, nullable: false)]
    protected DateTime $date_update;

    /**
     * @Column(name="`state`", type="string", length=45, nullable=true)
     */
    #[Column(type: Types::STRING, length: 45, nullable: true)]
    protected ?string $state = null;

    /** @var Collection<int, IntrigueHasEvenement> */
    #[OneToMany(mappedBy: 'intrigue', targetEntity: IntrigueHasEvenement::class, cascade: ['persist', 'remove'])]
    #[JoinColumn(name: 'id', referencedColumnName: 'intrigue_id', nullable: false)]
    protected Collection $intrigueHasEvenements;

    /** @var Collection<int, IntrigueHasGroupe> */
    #[OneToMany(mappedBy: 'intrigue', targetEntity: IntrigueHasGroupe::class, cascade: ['persist', 'remove'])]
    #[JoinColumn(name: 'id', referencedColumnName: 'intrigue_id', nullable: false)]
    protected Collection $intrigueHasGroupes;

    /** @var Collection<int, IntrigueHasGroupeSecondaire> */
    #[OneToMany(mappedBy: 'intrigue', targetEntity: IntrigueHasGroupeSecondaire::class, cascade: ['persist', 'remove'])]
    #[JoinColumn(name: 'id', referencedColumnName: 'intrigue_id', nullable: false)]
    protected Collection $intrigueHasGroupeSecondaires;

    /** @var Collection<int, IntrigueHasLieu> */
    #[OneToMany(mappedBy: 'intrigue', targetEntity: IntrigueHasLieu::class, cascade: ['persist', 'remove'])]
    #[JoinColumn(name: 'id', referencedColumnName: 'intrigue_id', nullable: false)]
    protected Collection $intrigueHasLieus;

    /** @var Collection<int, IntrigueHasDocument> */
    #[OneToMany(mappedBy: 'intrigue', targetEntity: IntrigueHasDocument::class, cascade: ['persist', 'remove'])]
    #[JoinColumn(name: 'id', referencedColumnName: 'intrigue_id', nullable: false)]
    protected Collection $intrigueHasDocuments;

    /** @var Collection<int, IntrigueHasModification> */
    #[OneToMany(mappedBy: 'intrigue', targetEntity: IntrigueHasModification::class, cascade: ['persist', 'remove'])]
    #[JoinColumn(name: 'id', referencedColumnName: 'intrigue_id', nullable: false)]
    protected Collection $intrigueHasModifications;

    /** @var Collection<int, IntrigueHasObjectif> */
    #[OneToMany(mappedBy: 'intrigue', targetEntity: IntrigueHasObjectif::class, cascade: ['persist', 'remove'])]
    #[JoinColumn(name: 'id', referencedColumnName: 'intrigue_id', nullable: false)]
    protected Collection $intrigueHasObjectifs;

    /** @var Collection<int, Relecture> */
    #[OneToMany(mappedBy: 'intrigue', targetEntity: Relecture::class, cascade: ['persist', 'remove'])]
    #[JoinColumn(name: 'id', referencedColumnName: 'intrigue_id', nullable: false)]
    protected Collection $relectures;

    #[ManyToOne(targetEntity: User::class, inversedBy: 'intrigues')]
    #[JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    protected ?User $user = null;

    public function __construct()
    {
        $this->intrigueHasEvenements = new ArrayCollection();
        $this->intrigueHasGroupes = new ArrayCollection();
        $this->intrigueHasGroupeSecondaires = new ArrayCollection();
        $this->intrigueHasLieus = new ArrayCollection();
        $this->intrigueHasDocuments = new ArrayCollection();
        $this->intrigueHasModifications = new ArrayCollection();
        $this->intrigueHasObjectifs = new ArrayCollection();
        $this->relectures = new ArrayCollection();
        $this->date_creation = new DateTime();
        $this->date_update = new DateTime();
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
     * Get the value of id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Set the value of description.
     */
    public function setDescription(?string $description): static
    {
        $this->description = $description ?? '';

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
     * Set the value of titre.
     */
    public function setTitre(?string $titre): static
    {
        $this->titre = $titre ?? '';

        return $this;
    }

    /**
     * Get the value of titre.
     */
    public function getTitre(): string
    {
        return $this->titre ?? '';
    }

    /**
     * Set the value of text.
     */
    public function setText(?string $text): static
    {
        $this->text = $text ?? '';

        return $this;
    }

    /**
     * Get the value of text.
     */
    public function getText(): string
    {
        return $this->text ?? '';
    }

    /**
     * Set the value of resolution.
     */
    public function setResolution(?string $resolution): static
    {
        $this->resolution = $resolution ?? '';

        return $this;
    }

    /**
     * Get the value of resolution.
     */
    public function getResolution(): string
    {
        return $this->resolution ?? '';
    }

    /**
     * Set the value of date_creation.
     */
    public function setDateCreation(DateTime $date_creation): static
    {
        $this->date_creation = $date_creation;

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
     * Set the value of date_update.
     */
    public function setDateUpdate(DateTime $date_update): static
    {
        $this->date_update = $date_update;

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
     * Set the value of state.
     */
    public function setState(string $state): static
    {
        $this->state = $state;

        return $this;
    }

    /**
     * Get the value of state.
     */
    public function getState(): string
    {
        return $this->state ?? '';
    }

    /**
     * Add IntrigueHasEvenement entity to collection (one to many).
     */
    public function addIntrigueHasEvenement(IntrigueHasEvenement $intrigueHasEvenement): static
    {
        $this->intrigueHasEvenements[] = $intrigueHasEvenement;

        return $this;
    }

    /**
     * Remove IntrigueHasEvenement entity from collection (one to many).
     */
    public function removeIntrigueHasEvenement(IntrigueHasEvenement $intrigueHasEvenement): static
    {
        $this->intrigueHasEvenements->removeElement($intrigueHasEvenement);

        return $this;
    }

    /**
     * Get IntrigueHasEvenement entity collection (one to many).
     */
    /** @return Collection<int, IntrigueHasEvenement> */
    public function getIntrigueHasEvenements(): Collection
    {
        return $this->intrigueHasEvenements;
    }

    /**
     * Add IntrigueHasGroupe entity to collection (one to many).
     */
    public function addIntrigueHasGroupe(IntrigueHasGroupe $intrigueHasGroupe): static
    {
        $this->intrigueHasGroupes[] = $intrigueHasGroupe;

        return $this;
    }

    /**
     * Remove IntrigueHasGroupe entity from collection (one to many).
     */
    public function removeIntrigueHasGroupe(IntrigueHasGroupe $intrigueHasGroupe): static
    {
        $this->intrigueHasGroupes->removeElement($intrigueHasGroupe);

        return $this;
    }

    /**
     * Get IntrigueHasGroupe entity collection (one to many).
     */
    /** @return Collection<int, IntrigueHasGroupe> */
    public function getIntrigueHasGroupes(): Collection
    {
        return $this->intrigueHasGroupes;
    }

    /**
     * Add IntrigueHasGroupeSecondaire entity to collection (one to many).
     */
    public function addIntrigueHasGroupeSecondaire(IntrigueHasGroupeSecondaire $intrigueHasGroupeSecondaire): static
    {
        $this->intrigueHasGroupeSecondaires[] = $intrigueHasGroupeSecondaire;

        return $this;
    }

    /**
     * Remove IntrigueHasGroupeSecondaire entity from collection (one to many).
     */
    public function removeIntrigueHasGroupeSecondaire(IntrigueHasGroupeSecondaire $intrigueHasGroupeSecondaire): static
    {
        $this->intrigueHasGroupeSecondaires->removeElement($intrigueHasGroupeSecondaire);

        return $this;
    }

    /**
     * Get IntrigueHasGroupeSecondaire entity collection (one to many).
     */
    /** @return Collection<int, IntrigueHasGroupeSecondaire> */
    public function getIntrigueHasGroupeSecondaires(): Collection
    {
        return $this->intrigueHasGroupeSecondaires;
    }

    /**
     * Add IntrigueHasLieu entity to collection (one to many).
     */
    public function addIntrigueHasLieu(IntrigueHasLieu $intrigueHasLieu): static
    {
        $this->intrigueHasLieus[] = $intrigueHasLieu;

        return $this;
    }

    /**
     * Remove IntrigueHasLieu entity from collection (one to many).
     */
    public function removeIntrigueHasLieu(IntrigueHasLieu $intrigueHasLieu): static
    {
        $this->intrigueHasLieus->removeElement($intrigueHasLieu);

        return $this;
    }

    /**
     * Get IntrigueHasLieu entity collection (one to many).
     */
    /** @return Collection<int, IntrigueHasLieu> */
    public function getIntrigueHasLieus(): Collection
    {
        return $this->intrigueHasLieus;
    }

    /**
     * Add IntrigueHasDocument entity to collection (one to many).
     */
    public function addIntrigueHasDocument(IntrigueHasDocument $intrigueHasDocument): static
    {
        $this->intrigueHasDocuments[] = $intrigueHasDocument;

        return $this;
    }

    /**
     * Remove IntrigueHasDocument entity from collection (one to many).
     */
    public function removeIntrigueHasDocument(IntrigueHasDocument $intrigueHasDocument): static
    {
        $this->intrigueHasDocuments->removeElement($intrigueHasDocument);

        return $this;
    }

    /**
     * Get IntrigueHasDocument entity collection (one to many).
     */
    /** @return Collection<int, IntrigueHasDocument> */
    public function getIntrigueHasDocuments(): Collection
    {
        return $this->intrigueHasDocuments;
    }

    /**
     * Add IntrigueHasModification entity to collection (one to many).
     */
    public function addIntrigueHasModification(IntrigueHasModification $intrigueHasModification): static
    {
        $this->intrigueHasModifications[] = $intrigueHasModification;

        return $this;
    }

    /**
     * Remove IntrigueHasModification entity from collection (one to many).
     */
    public function removeIntrigueHasModification(IntrigueHasModification $intrigueHasModification): static
    {
        $this->intrigueHasModifications->removeElement($intrigueHasModification);

        return $this;
    }

    /**
     * Get IntrigueHasModification entity collection (one to many).
     */
    /** @return Collection<int, IntrigueHasModification> */
    public function getIntrigueHasModifications(): Collection
    {
        return $this->intrigueHasModifications;
    }

    /**
     * Add IntrigueHasObjectif entity to collection (one to many).
     */
    public function addIntrigueHasObjectif(IntrigueHasObjectif $intrigueHasObjectif): static
    {
        $this->intrigueHasObjectifs[] = $intrigueHasObjectif;

        return $this;
    }

    /**
     * Remove IntrigueHasObjectif entity from collection (one to many).
     */
    public function removeIntrigueHasObjectif(IntrigueHasObjectif $intrigueHasObjectif): static
    {
        $this->intrigueHasObjectifs->removeElement($intrigueHasObjectif);

        return $this;
    }

    /**
     * Get IntrigueHasObjectif entity collection (one to many).
     */
    /** @return Collection<int, IntrigueHasObjectif> */
    public function getIntrigueHasObjectifs(): Collection
    {
        return $this->intrigueHasObjectifs;
    }

    /**
     * Add Relecture entity to collection (one to many).
     */
    public function addRelecture(Relecture $relecture): static
    {
        $this->relectures[] = $relecture;

        return $this;
    }

    /**
     * Remove Relecture entity from collection (one to many).
     */
    public function removeRelecture(Relecture $relecture): static
    {
        $this->relectures->removeElement($relecture);

        return $this;
    }

    /**
     * Get Relecture entity collection (one to many).
     */
    /** @return Collection<int, Relecture> */
    public function getRelectures(): Collection
    {
        return $this->relectures;
    }

    /**
     * Set User entity (many to one).
     */
    public function setUser(?User $User = null): static
    {
        $this->user = $User;

        return $this;
    }

    /**
     * Get User entity (many to one).
     */
    public function getUser(): User
    {
        return $this->user;
    }

    /* public function __sleep()
     * {
     * return ['id', 'description', 'titre', 'text', 'resolution', 'date_creation', 'date_update', 'User_id', 'state'];
     * } */
}
