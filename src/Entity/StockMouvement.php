<?php

namespace App\Entity;

use App\Repository\StockMouvementRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StockMouvementRepository::class)]
class StockMouvement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'stockMouvements')]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockObjet $objetOrigine = null;

    #[ORM\ManyToOne(inversedBy: 'stockMouvementsDestination')]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockObjet $objetDestination = null;

    #[ORM\Column]
    private ?int $quantite = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockLocalisation $localisationOrigine = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockLocalisation $localisationDestination = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?StockRangement $rangementOrigine = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?StockRangement $rangementDestination = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $responsable = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateMouvement;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaire = null;

    public function __construct()
    {
        $this->dateMouvement = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getObjetOrigine(): ?StockObjet
    {
        return $this->objetOrigine;
    }

    public function setObjetOrigine(StockObjet $objetOrigine): static
    {
        $this->objetOrigine = $objetOrigine;

        return $this;
    }

    public function getObjetDestination(): ?StockObjet
    {
        return $this->objetDestination;
    }

    public function setObjetDestination(StockObjet $objetDestination): static
    {
        $this->objetDestination = $objetDestination;

        return $this;
    }

    public function getQuantite(): ?int
    {
        return $this->quantite;
    }

    public function setQuantite(int $quantite): static
    {
        if ($quantite <= 0) {
            throw new \InvalidArgumentException(
                'La quantité déplacée doit être strictement supérieure à zéro.'
            );
        }

        $this->quantite = $quantite;

        return $this;
    }

    public function getLocalisationOrigine(): ?StockLocalisation
    {
        return $this->localisationOrigine;
    }

    public function setLocalisationOrigine(StockLocalisation $localisationOrigine): static
    {
        $this->localisationOrigine = $localisationOrigine;

        return $this;
    }

    public function getLocalisationDestination(): ?StockLocalisation
    {
        return $this->localisationDestination;
    }

    public function setLocalisationDestination(StockLocalisation $localisationDestination): static
    {
        $this->localisationDestination = $localisationDestination;

        return $this;
    }

    public function getRangementOrigine(): ?StockRangement
    {
        return $this->rangementOrigine;
    }

    public function setRangementOrigine(?StockRangement $rangementOrigine): static
    {
        if (
            $rangementOrigine !== null
            && $this->localisationOrigine !== null
            && $rangementOrigine->getLocalisation() !== $this->localisationOrigine
        ) {
            throw new \InvalidArgumentException(
                'Le rangement d’origine ne correspond pas à la localisation d’origine.'
            );
        }

        $this->rangementOrigine = $rangementOrigine;

        return $this;
    }

    public function getRangementDestination(): ?StockRangement
    {
        return $this->rangementDestination;
    }

    public function setRangementDestination(?StockRangement $rangementDestination): static
    {
        if (
            $rangementDestination !== null
            && $this->localisationDestination !== null
            && $rangementDestination->getLocalisation() !== $this->localisationDestination
        ) {
            throw new \InvalidArgumentException(
                'Le rangement de destination ne correspond pas à la localisation de destination.'
            );
        }

        $this->rangementDestination = $rangementDestination;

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

    public function getDateMouvement(): \DateTimeImmutable
    {
        return $this->dateMouvement;
    }

    public function setDateMouvement(\DateTimeImmutable $dateMouvement): static
    {
        $this->dateMouvement = $dateMouvement;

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
}
