<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\NavireEtat;
use App\Repository\NavireOpusRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un navire pendant un opus : son numéro sur la carte, sa position et son état.
 */
#[ORM\Entity(repositoryClass: NavireOpusRepository::class)]
#[ORM\Table(name: 'navire_opus')]
#[ORM\UniqueConstraint(name: 'uniq_navire_opus', columns: ['navire_id', 'gn_id'])]
class NavireOpus
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Navire::class, inversedBy: 'opus')]
    #[ORM\JoinColumn(name: 'navire_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Navire $navire;

    #[ORM\ManyToOne(targetEntity: Gn::class)]
    #[ORM\JoinColumn(name: 'gn_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Gn $gn;

    /** Rang du navire dans son groupe pour cet opus, de 1 à N. Enregistré : un naufrage ne change pas les cartes passées. */
    #[ORM\Column]
    private int $indice;

    #[ORM\Column(length: 16, enumType: NavireEtat::class)]
    private NavireEtat $etat = NavireEtat::A_FLOT;

    /** Point GeoJSON choisi sur la carte. Null si seul le lieu est connu : la carte place alors le navire elle-même. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $geojson = null;

    #[ORM\ManyToOne(targetEntity: ZoneMaritime::class)]
    #[ORM\JoinColumn(name: 'zone_maritime_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?ZoneMaritime $zoneMaritime = null;

    #[ORM\ManyToOne(targetEntity: Fleuve::class)]
    #[ORM\JoinColumn(name: 'fleuve_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Fleuve $fleuve = null;

    /** Fief du port, ou fief le plus proche sur un fleuve. */
    #[ORM\ManyToOne(targetEntity: Territoire::class)]
    #[ORM\JoinColumn(name: 'territoire_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Territoire $territoire = null;

    #[ORM\Column]
    private bool $auPort = false;

    /** Faux tant qu'un scénariste n'a pas validé une position déduite d'un texte. */
    #[ORM\Column]
    private bool $confirme = true;

    /** Emplacement tel qu'il était écrit avant l'enregistrement des navires. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $texteOrigine = null;

    public function __construct(Navire $navire, Gn $gn, int $indice)
    {
        $this->navire = $navire;
        $this->gn = $gn;
        $this->indice = $indice;
        $navire->addOpus($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNavire(): Navire
    {
        return $this->navire;
    }

    public function getGn(): Gn
    {
        return $this->gn;
    }

    public function getIndice(): int
    {
        return $this->indice;
    }

    /** Numéro écrit sur la carte : <numéro du groupe>-<indice>. */
    public function getNumeroCarte(): string
    {
        return $this->navire->getGroupe()->getNumero() . '-' . $this->indice;
    }

    public function getEtat(): NavireEtat
    {
        return $this->etat;
    }

    public function setEtat(NavireEtat $etat): static
    {
        $this->etat = $etat;

        return $this;
    }

    public function getGeojson(): ?string
    {
        return $this->geojson;
    }

    public function getZoneMaritime(): ?ZoneMaritime
    {
        return $this->zoneMaritime;
    }

    public function getFleuve(): ?Fleuve
    {
        return $this->fleuve;
    }

    public function getTerritoire(): ?Territoire
    {
        return $this->territoire;
    }

    public function isAuPort(): bool
    {
        return $this->auPort;
    }

    public function estPlace(): bool
    {
        return null !== $this->geojson || null !== $this->zoneMaritime || null !== $this->fleuve || null !== $this->territoire;
    }

    public function placerEnMer(ZoneMaritime $zone, ?string $geojson = null): static
    {
        return $this->placer($geojson, zone: $zone);
    }

    public function placerSurFleuve(?Fleuve $fleuve, ?Territoire $proche, ?string $geojson = null): static
    {
        return $this->placer($geojson, fleuve: $fleuve, territoire: $proche);
    }

    public function placerAuPort(Territoire $fief, ?string $geojson = null): static
    {
        return $this->placer($geojson, territoire: $fief, auPort: true);
    }

    public function retirerPosition(): static
    {
        return $this->placer(null);
    }

    /** Même position qu'à l'opus précédent. */
    public function reprendrePosition(self $precedent): static
    {
        $this->placer($precedent->geojson, $precedent->zoneMaritime, $precedent->fleuve, $precedent->territoire, $precedent->auPort);
        $this->confirme = $precedent->confirme;
        $this->texteOrigine = $precedent->estPlace() ? null : $precedent->texteOrigine;

        return $this;
    }

    private function placer(?string $geojson, ?ZoneMaritime $zone = null, ?Fleuve $fleuve = null, ?Territoire $territoire = null, bool $auPort = false): static
    {
        $this->geojson = $geojson;
        $this->zoneMaritime = $zone;
        $this->fleuve = $fleuve;
        $this->territoire = $territoire;
        $this->auPort = $auPort;

        return $this;
    }

    public function isConfirme(): bool
    {
        return $this->confirme;
    }

    public function setConfirme(bool $confirme): static
    {
        $this->confirme = $confirme;

        return $this;
    }

    public function getTexteOrigine(): ?string
    {
        return $this->texteOrigine;
    }

    public function setTexteOrigine(?string $texteOrigine): static
    {
        $this->texteOrigine = $texteOrigine;

        return $this;
    }

    /** Lieu en toutes lettres : zone maritime, port, ou fleuve avec le territoire le plus proche. */
    public function getLieu(): string
    {
        if (null !== $this->zoneMaritime) {
            return $this->zoneMaritime->getNom();
        }

        $fief = $this->territoire?->getNom();
        if ($this->auPort && null !== $fief) {
            return 'Port de ' . $fief;
        }

        if (null === $this->fleuve && null === $fief) {
            return null === $this->geojson ? 'Position inconnue' : 'Hors des zones connues';
        }

        $fleuve = null === $this->fleuve ? 'Fleuve' : $this->fleuve->getNom() . ' (fleuve)';

        return null === $fief ? $fleuve : $fleuve . ', près de ' . $fief;
    }
}
