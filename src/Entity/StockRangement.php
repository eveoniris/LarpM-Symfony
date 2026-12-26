<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StockRangementRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StockRangementRepository::class)]
#[ORM\Table]
#[ORM\UniqueConstraint(name: 'UNIQ_STOCK_RANGEMENT_LOCALISATION_CODE', columns: ['localisation_id', 'code'])]
class StockRangement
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

    #[ORM\ManyToOne(inversedBy: 'stockRangements')]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockLocalisation $localisation = null;

    #[ORM\Column]
    private bool $actif = true;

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

    public function getLocalisation(): ?StockLocalisation
    {
        return $this->localisation;
    }

    public function setLocalisation(StockLocalisation $localisation): static
    {
        if ($this->localisation === $localisation) {
            return $this;
        }

        if ($this->localisation !== null) {
            $this->localisation->getStockRangements()->removeElement($this);
        }

        $this->localisation = $localisation;

        if (!$localisation->getStockRangements()->contains($this)) {
            $localisation->getStockRangements()->add($this);
        }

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
}
