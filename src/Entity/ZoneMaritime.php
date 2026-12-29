<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ZoneMaritimeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Zone de navigation de la Magna Carta (Mer des pirates, Baie d'Argos...).
 */
#[ORM\Entity(repositoryClass: ZoneMaritimeRepository::class)]
#[ORM\Table(name: 'zone_maritime')]
#[ORM\UniqueConstraint(name: 'uniq_zone_maritime_nom', columns: ['nom'])]
class ZoneMaritime
{
    public const int NOM_LONGUEUR_MAX = 100;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: self::NOM_LONGUEUR_MAX)]
    private string $nom;

    /** Feature GeoJSON (Polygon), dans le même repère que le tracé des territoires. */
    #[ORM\Column(type: Types::TEXT)]
    private string $geojson;

    public function __construct(string $nom, string $geojson)
    {
        $this->nom = $nom;
        $this->geojson = $geojson;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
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
}
