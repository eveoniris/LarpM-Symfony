<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StockRetourRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StockRetourRepository::class)]
class StockRetour
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $dateRetour = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $responsable = null;

    /** Personne qui a reçu les objets, si elle n'a pas de compte reconnu. */
    #[ORM\Column(length: 150, nullable: true)]
    private ?string $responsableNom = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaire = null;

    #[ORM\ManyToOne(inversedBy: 'stockRetours')]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockEmprunt $emprunt = null;

    /**
     * @var Collection<int, StockRetourObjet>
     */
    #[ORM\OneToMany(targetEntity: StockRetourObjet::class, mappedBy: 'retour')]
    private Collection $stockRetourObjets;

    public function __construct()
    {
        $this->dateRetour = new \DateTimeImmutable('today');
        $this->stockRetourObjets = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDateRetour(): ?\DateTimeImmutable
    {
        return $this->dateRetour;
    }

    public function setDateRetour(\DateTimeImmutable $dateRetour): static
    {
        $this->dateRetour = $dateRetour;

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

    public function getResponsableNom(): ?string
    {
        return $this->responsableNom;
    }

    public function setResponsableNom(?string $responsableNom): static
    {
        $this->responsableNom = $responsableNom;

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

    public function getEmprunt(): ?StockEmprunt
    {
        return $this->emprunt;
    }

    public function setEmprunt(StockEmprunt $emprunt): static
    {
        $this->emprunt = $emprunt;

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
            $stockRetourObjet->setRetour($this);
        }

        return $this;
    }

    public function removeStockRetourObjet(StockRetourObjet $stockRetourObjet): static
    {
        // On conserve les retours pour préserver l'historique.
        return $this;
    }
}
