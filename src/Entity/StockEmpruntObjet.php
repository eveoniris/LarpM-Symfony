<?php

namespace App\Entity;

use App\Repository\StockEmpruntObjetRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StockEmpruntObjetRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_STOCK_EMPRUNT_OBJET_EMPRUNT_OBJET', columns: ['emprunt_id', 'objet_id'])]
class StockEmpruntObjet
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'stockEmpruntObjets')]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockEmprunt $emprunt = null;

    #[ORM\ManyToOne(inversedBy: 'stockEmpruntObjets')]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockObjet $objet = null;

    #[ORM\Column]
    private ?int $quantiteEmpruntee = null;

    #[ORM\Column]
    private int $quantiteRetournee = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $quantiteRegularisee = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaire = null;

    /**
     * @var Collection<int, StockRetourObjet>
     */
    #[ORM\OneToMany(
        targetEntity: StockRetourObjet::class,
        mappedBy: 'empruntObjet'
    )]
    private Collection $stockRetourObjets;

    public function __construct()
    {
        $this->stockRetourObjets = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmprunt(): ?StockEmprunt
    {
        return $this->emprunt;
    }

    public function setEmprunt(StockEmprunt $emprunt): static
    {
        $this->emprunt = $emprunt;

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

    public function getQuantiteEmpruntee(): ?int
    {
        return $this->quantiteEmpruntee;
    }

    public function setQuantiteEmpruntee(int $quantiteEmpruntee): static
    {
        if ($quantiteEmpruntee <= 0) {
            throw new \InvalidArgumentException(
                'La quantité empruntée doit être supérieure à zéro.'
            );
        }

        if ($quantiteEmpruntee < ($this->quantiteRetournee + $this->quantiteRegularisee)) {
            throw new \InvalidArgumentException(
                'La quantité empruntée ne peut pas être inférieure à la quantité déjà retournée.'
            );
        }

        $this->quantiteEmpruntee = $quantiteEmpruntee;

        return $this;
    }

    public function getQuantiteRetournee(): int
    {
        return $this->quantiteRetournee;
    }

    public function getQuantiteRegularisee(): int
    {
        return $this->quantiteRegularisee;
    }

    public function getQuantiteRestante(): int
    {
        return max(
            0,
            ($this->quantiteEmpruntee ?? 0)
                - $this->quantiteRetournee
                - $this->quantiteRegularisee
        );
    }

    private function verifierQuantiteComptable(int $quantite): void
    {
        if ($quantite <= 0) {
            throw new \InvalidArgumentException(
                'La quantite doit etre superieure a zero.'
            );
        }

        if ($this->quantiteEmpruntee === null) {
            throw new \LogicException(
                'La quantite empruntee doit etre definie avant un retour.'
            );
        }

        if (
            $this->quantiteRetournee
            + $this->quantiteRegularisee
            + $quantite
            > $this->quantiteEmpruntee
        ) {
            throw new \InvalidArgumentException(
                'La quantite comptabilisee ne peut pas depasser la quantite empruntee.'
            );
        }
    }

    public function ajouterRetour(int $quantite): static
    {
        return $this->ajouterRetourPhysique($quantite);
    }

    public function ajouterRetourPhysique(int $quantite): static
    {
        $this->verifierQuantiteComptable($quantite);
        $this->quantiteRetournee += $quantite;

        return $this;
    }

    public function ajouterRegularisation(int $quantite): static
    {
        $this->verifierQuantiteComptable($quantite);
        $this->quantiteRegularisee += $quantite;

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

    /**
     * @return Collection<int, StockRetourObjet>
     */
    public function getStockRetourObjets(): Collection
    {
        return $this->stockRetourObjets;
    }

    public function addStockRetourObjet(StockRetourObjet $stockRetourObjet): static
    {
        if (!$this->stockRetourObjets->contains($stockRetourObjet)) {
            $this->stockRetourObjets->add($stockRetourObjet);
            $stockRetourObjet->setEmpruntObjet($this);
        }

        return $this;
    }

    public function removeStockRetourObjet(StockRetourObjet $stockRetourObjet): static
    {
        // On conserve les retours pour préserver l'historique.
        return $this;
    }

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $raisonEmprunt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lieuUtilisation = null;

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
