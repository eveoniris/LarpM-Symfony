<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\OneToMany;
use SensitiveParameter;

#[ORM\Entity]
#[ORM\Table(name: 'token')]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'discr', type: 'string')]
#[ORM\DiscriminatorMap(['base' => 'BaseToken', 'extended' => 'Token'])]
abstract class BaseToken
{
    #[Id, Column(type: Types::INTEGER), GeneratedValue(strategy: 'AUTO')]
    protected ?int $id = null;

    #[Column(type: Types::STRING, length: 45)]
    protected string $label = '';

    #[Column(type: Types::STRING, nullable: true)]
    protected ?string $description = null;

    #[Column(type: Types::STRING, length: 45)]
    protected string $tag = '';

    /** Années ajoutées à l'âge réel (négatif : rajeunit). */
    #[Column(name: 'annees_age', type: Types::INTEGER, options: ['default' => 0])]
    protected int $anneesAge = 0;

    /** Années ajoutées à l'espérance de vie (négatif : la réduit). */
    #[Column(name: 'annees_esperance', type: Types::INTEGER, options: ['default' => 0])]
    protected int $anneesEsperance = 0;

    /** @var Collection<int, PersonnageHasToken> */
    #[OneToMany(mappedBy: 'token', targetEntity: PersonnageHasToken::class)]
    #[JoinColumn(name: 'id', referencedColumnName: 'token_id', nullable: false)]
    protected Collection $personnageHasTokens;

    public function __construct()
    {
        $this->personnageHasTokens = new ArrayCollection();
    }

    /**
     * Set the value of id.
     */
    public function setId(int $id): static
    {
        $this->id = $id;

        return $this;
    }

    /**
     * Get the value of id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Set the value of label.
     */
    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Get the value of label.
     */
    public function getLabel(): string
    {
        return $this->label ?? '';
    }

    /**
     * Set the value of description.
     */
    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Get the value of description.
     */
    public function getDescription(): string
    {
        return $this->description ?? '';
    }

    /**
     * Set the value of tag.
     */
    public function setTag(string $tag): static
    {
        $this->tag = $tag;

        return $this;
    }

    /**
     * Get the value of tag.
     */
    public function getTag(): string
    {
        return $this->tag;
    }

    /**
     * Add PersonnageHasToken entity to collection (one to many).
     */
    public function addPersonnageHasToken(#[SensitiveParameter] PersonnageHasToken $personnageHasToken): static
    {
        $this->personnageHasTokens[] = $personnageHasToken;

        return $this;
    }

    /**
     * Remove PersonnageHasToken entity from collection (one to many).
     */
    public function removePersonnageHasToken(#[SensitiveParameter] PersonnageHasToken $personnageHasToken): static
    {
        $this->personnageHasTokens->removeElement($personnageHasToken);

        return $this;
    }

    /**
     * Get PersonnageHasToken entity collection (one to many).
     *
     * @return Collection<int, PersonnageHasToken>
     */
    public function getPersonnageHasTokens(): Collection
    {
        return $this->personnageHasTokens;
    }

    /* public function __sleep()
     * {
     * return ['id', 'label', 'description', 'tag'];
     * } */

    public function getAnneesAge(): int
    {
        return $this->anneesAge;
    }

    public function setAnneesAge(int $anneesAge): static
    {
        $this->anneesAge = $anneesAge;

        return $this;
    }

    public function getAnneesEsperance(): int
    {
        return $this->anneesEsperance;
    }

    public function setAnneesEsperance(int $anneesEsperance): static
    {
        $this->anneesEsperance = $anneesEsperance;

        return $this;
    }
}
