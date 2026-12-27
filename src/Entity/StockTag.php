<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StockTagRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StockTagRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_STOCK_TAG_FAMILLE_NOM', columns: ['famille', 'nom'])]
class StockTag
{
    /** Familles de la nomenclature, dans leur ordre d'affichage. D'autres peuvent être créées avec une étiquette. */
    public const array FAMILLES = ['Armement', 'Outil', 'Costume Grimage', 'Bijoux', 'Matières', 'Décoration', 'Domaine', 'Logistique'];

    /** Cette famille se choisit dans la liste « Matière » des caractéristiques d'un objet, et non parmi les cases à cocher. */
    public const string MATIERES = 'Matières';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    private ?string $nom = null;

    /** Un même nom peut exister dans deux familles (exemple : Eclairage, en Décoration et en Logistique). */
    #[ORM\Column(length: 50, nullable: true)]
    private ?string $famille = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    private ?bool $actif = null;

    /**
     * @var Collection<int, StockObjet>
     */
    #[ORM\ManyToMany(targetEntity: StockObjet::class, mappedBy: 'tags')]
    private Collection $stockObjets;

    public function __construct()
    {
        $this->stockObjets = new ArrayCollection();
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

    public function getFamille(): ?string
    {
        return $this->famille;
    }

    public function estMatiere(): bool
    {
        return self::MATIERES === $this->famille;
    }

    public function setFamille(?string $famille): static
    {
        $this->famille = $famille;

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
     * @return Collection<int, StockObjet>
     */
    public function getStockObjets(): Collection
    {
        return $this->stockObjets;
    }

    public function addStockObjet(StockObjet $stockObjet): static
    {
        if (!$this->stockObjets->contains($stockObjet)) {
            $this->stockObjets->add($stockObjet);
            $stockObjet->addTag($this);
        }

        return $this;
    }

    public function removeStockObjet(StockObjet $stockObjet): static
    {
        if ($this->stockObjets->removeElement($stockObjet)) {
            $stockObjet->removeTag($this);
        }

        return $this;
    }
}
