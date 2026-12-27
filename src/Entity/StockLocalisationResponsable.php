<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StockLocalisationResponsableRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StockLocalisationResponsableRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_STOCK_LOC_RESP', columns: ['localisation_id', 'responsable_id'])]
class StockLocalisationResponsable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'stockLocalisationResponsables')]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockLocalisation $localisation = null;

    #[ORM\ManyToOne(inversedBy: 'stockLocalisationResponsables')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $responsable = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $actif = true;

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLocalisation(): ?StockLocalisation
    {
        return $this->localisation;
    }

    public function setLocalisation(StockLocalisation $localisation): static
    {
        $this->localisation = $localisation;

        return $this;
    }

    public function getResponsable(): ?User
    {
        return $this->responsable;
    }

    public function setResponsable(User $responsable): static
    {
        $this->responsable = $responsable;

        return $this;
    }
}
