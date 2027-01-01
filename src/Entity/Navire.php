<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\NavireRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Navire d'un groupe. Son id et son numéro dans le groupe ne changent jamais : ils suivent son histoire d'opus en opus.
 *
 * Ce qui change à chaque opus (numéro sur la carte, position, état) est dans NavireOpus.
 */
#[ORM\Entity(repositoryClass: NavireRepository::class)]
#[ORM\Table(name: 'navire')]
#[ORM\UniqueConstraint(name: 'uniq_navire_groupe_numero', columns: ['groupe_id', 'numero'])]
class Navire
{
    public const int ALIAS_LONGUEUR_MAX = 100;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Groupe::class)]
    #[ORM\JoinColumn(name: 'groupe_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Groupe $groupe;

    /** Numéro permanent au sein du groupe. */
    #[ORM\Column]
    private int $numero;

    /** Nom donné par le navigateur du groupe. */
    #[ORM\Column(length: self::ALIAS_LONGUEUR_MAX, nullable: true)]
    private ?string $alias = null;

    /** @var Collection<int, NavireOpus> */
    #[ORM\OneToMany(targetEntity: NavireOpus::class, mappedBy: 'navire', cascade: ['persist', 'remove'])]
    private Collection $opus;

    public function __construct(Groupe $groupe, int $numero)
    {
        $this->groupe = $groupe;
        $this->numero = $numero;
        $this->opus = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGroupe(): Groupe
    {
        return $this->groupe;
    }

    public function getNumero(): int
    {
        return $this->numero;
    }

    public function getAlias(): ?string
    {
        return $this->alias;
    }

    public function setAlias(?string $alias): static
    {
        $alias = mb_substr(trim((string) $alias), start: 0, length: self::ALIAS_LONGUEUR_MAX);
        $this->alias = '' === $alias ? null : $alias;

        return $this;
    }

    /** @return Collection<int, NavireOpus> */
    public function getOpus(): Collection
    {
        return $this->opus;
    }

    public function addOpus(NavireOpus $opus): static
    {
        if (!$this->opus->contains($opus)) {
            $this->opus->add($opus);
        }

        return $this;
    }
}
