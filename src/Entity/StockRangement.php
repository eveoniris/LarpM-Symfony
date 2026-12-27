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
    /** Rangement présent dans chaque localisation, pour les objets posés hors de toute caisse. */
    public const string HORS_RANGEMENT = 'NA';

    public const array TYPES = [
        'Armoire',
        'Bac',
        'Boîte',
        'Buffet',
        'Caisse',
        'Cantine',
        'Carton',
        'Coffre',
        'Étagère',
        'Malle',
        'Palette',
        'Panier',
        'Portant',
        'Sac',
        'Valise',
        'Autre',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Nom calculé à partir du type, du code et de la couleur : voir decrire(). */
    #[ORM\Column(length: 100)]
    private ?string $nom = null;

    #[ORM\Column(length: 20)]
    private ?string $code = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $type = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $couleur = null;

    /** Commentaire court. */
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

    public function estHorsRangement(): bool
    {
        return self::HORS_RANGEMENT === $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = strtoupper(trim($code));

        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function getCouleur(): ?string
    {
        return $this->couleur;
    }

    /**
     * Enregistre le code et ce qui décrit le contenant, puis recalcule le nom.
     */
    public function decrire(string $code, ?string $type = null, ?string $couleur = null, ?string $commentaire = null): static
    {
        if (null !== $type && !in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Choisissez un type de rangement de la liste.');
        }
        if (null !== $couleur && !in_array($couleur, StockObjet::COULEURS, true)) {
            throw new \InvalidArgumentException('Choisissez une couleur de la liste.');
        }

        $this->setCode($code);
        $this->type = $type;
        $this->couleur = $couleur;
        $this->description = $commentaire;
        $this->nom = $this->estHorsRangement() ? 'Hors rangement' : trim(($type ?? 'Rangement') . ' ' . $this->code . ' ' . $couleur);

        return $this;
    }

    /**
     * Type et couleur, ou commentaire à défaut (vide si rien n'est renseigné).
     */
    public function getResume(): string
    {
        $resume = trim($this->type . ' ' . $this->couleur);
        if (null !== $this->description && '' !== $this->description) {
            $resume .= ('' === $resume ? '' : ', ') . mb_strimwidth($this->description, 0, 40, '…');
        }

        return $resume;
    }

    /**
     * Créé automatiquement et jamais décrit.
     */
    public function estVierge(): bool
    {
        return null === $this->type && null === $this->couleur && null === $this->description;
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
