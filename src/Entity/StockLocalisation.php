<?php

namespace App\Entity;

use App\Repository\StockLocalisationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StockLocalisationRepository::class)]
#[ORM\Table]
#[ORM\UniqueConstraint(name: 'UNIQ_STOCK_LOCALISATION_CODE', columns: ['code'])]
class StockLocalisation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private ?string $nom = null;

    #[ORM\Column(length: 20)]
    private ?string $code = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    private ?bool $actif = true;

    /**
     * @var Collection<int, StockRangement>
     */
    #[ORM\OneToMany(targetEntity: StockRangement::class, mappedBy: 'localisation')]
    private Collection $stockRangements;

    /**
     * @var Collection<int, StockLocalisationResponsable>
     */
    #[ORM\OneToMany(targetEntity: StockLocalisationResponsable::class, mappedBy: 'localisation')]
    private Collection $stockLocalisationResponsables;

    public function __construct()
    {
        $this->stockRangements = new ArrayCollection();
        $this->stockLocalisationResponsables = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = strtoupper(trim($code));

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

    public function isActif(): ?bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    /**
     * @return Collection<int, StockRangement>
     */
    public function getStockRangements(): Collection
    {
        return $this->stockRangements;
    }

    public function addStockRangement(StockRangement $stockRangement): static
    {
        if (!$this->stockRangements->contains($stockRangement)) {
            $this->stockRangements->add($stockRangement);
            $stockRangement->setLocalisation($this);
        }

        return $this;
    }

    public function removeStockRangement(StockRangement $stockRangement): static
    {
        if ($stockRangement->getLocalisation() === $this) {
            throw new \LogicException(
                'Un rangement ne peut pas être détaché de sa localisation. Attribuez-lui une autre localisation ou désactivez-le.'
            );
        }

        $this->stockRangements->removeElement($stockRangement);

        return $this;
    }

    /**
     * @return Collection<int, StockLocalisationResponsable>
     */
    public function getStockLocalisationResponsables(): Collection
    {
        return $this->stockLocalisationResponsables;
    }

    public function addStockLocalisationResponsable(StockLocalisationResponsable $association): static
    {
        if (!$this->stockLocalisationResponsables->contains($association)) {
            $this->stockLocalisationResponsables->add($association);
            $association->setLocalisation($this);
        }

        return $this;
    }
}

