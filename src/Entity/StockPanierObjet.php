<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table]
#[ORM\UniqueConstraint(name: 'UNIQ_STOCK_PANIER_OBJET_PANIER_OBJET', columns: ['panier_id', 'objet_id'])]
class StockPanierObjet
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'lignes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?StockPanier $panier = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockObjet $objet = null;

    #[ORM\Column]
    private int $quantite = 1;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $raisonEmprunt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lieuUtilisation = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPanier(): ?StockPanier
    {
        return $this->panier;
    }

    public function setPanier(?StockPanier $panier): static
    {
        $this->panier = $panier;

        return $this;
    }

    public function getObjet(): ?StockObjet
    {
        return $this->objet;
    }

    public function setObjet(StockObjet $objet): static
    {
        $this->objet = $objet;

        return $this;
    }

    public function getQuantite(): int
    {
        return $this->quantite;
    }

    public function setQuantite(int $quantite): static
    {
        $this->quantite = $quantite;

        return $this;
    }

    public function getRaisonEmprunt(): ?string
    {
        return $this->raisonEmprunt;
    }

    public function setRaisonEmprunt(?string $raisonEmprunt): static
    {
        $this->raisonEmprunt = $raisonEmprunt;

        return $this;
    }

    public function getLieuUtilisation(): ?string
    {
        return $this->lieuUtilisation;
    }

    public function setLieuUtilisation(?string $lieuUtilisation): static
    {
        $this->lieuUtilisation = $lieuUtilisation;

        return $this;
    }
}
