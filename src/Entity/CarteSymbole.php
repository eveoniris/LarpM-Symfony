<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CarteSymboleType;
use App\Repository\CarteSymboleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Symbole de la Magna Carta : raid, pillage, conquête, soutien, navire, zone d'exploration, grande route commerciale,
 * ville ou capitale.
 */
#[ORM\Entity(repositoryClass: CarteSymboleRepository::class)]
#[ORM\Table(name: 'carte_symbole')]
#[ORM\Index(columns: ['gn_id'], name: 'idx_carte_symbole_gn')]
class CarteSymbole
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32, enumType: CarteSymboleType::class)]
    private CarteSymboleType $type;

    /** Feature GeoJSON, dans le même repère que le tracé des territoires. */
    #[ORM\Column(type: Types::TEXT)]
    private string $geojson;

    /** Nom écrit sur le symbole (groupe qui mène le raid, propriétaire du navire...). */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $libelle = null;

    /** Opus concerné, null pour un symbole permanent. */
    #[ORM\ManyToOne(targetEntity: Gn::class)]
    #[ORM\JoinColumn(name: 'gn_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Gn $gn = null;

    public function __construct(CarteSymboleType $type, string $geojson, ?Gn $gn = null)
    {
        $this->type = $type;
        $this->geojson = $geojson;
        $this->gn = $gn;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): CarteSymboleType
    {
        return $this->type;
    }

    public function getGeojson(): string
    {
        return $this->geojson;
    }

    public function setGeojson(string $geojson): static
    {
        $this->geojson = $geojson;

        return $this;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function setLibelle(?string $libelle): static
    {
        $libelle = mb_substr(trim((string) $libelle), start: 0, length: 100);
        $this->libelle = '' === $libelle ? null : $libelle;

        return $this;
    }

    public function getGn(): ?Gn
    {
        return $this->gn;
    }
}
