<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use SensitiveParameter;

#[ORM\Entity]
#[ORM\Table(name: 'personnage_has_token')]
#[ORM\Index(columns: ['token_id'], name: 'fk_personnage_has_token_token1_idx')]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'discr', type: 'string')]
#[ORM\DiscriminatorMap(['base' => 'BasePersonnageHasToken', 'extended' => 'PersonnageHasToken'])]
abstract class BasePersonnageHasToken
{
    #[Id, Column(type: Types::INTEGER), GeneratedValue(strategy: 'AUTO')]
    protected ?int $id = null;

    #[ManyToOne(targetEntity: Personnage::class, inversedBy: 'personnageHasTokens')]
    #[JoinColumn(name: 'personnage_id', referencedColumnName: 'id', nullable: false)]
    protected Personnage $personnage;

    #[ManyToOne(targetEntity: Token::class, inversedBy: 'personnageHasTokens')]
    #[JoinColumn(name: 'token_id', referencedColumnName: 'id', nullable: false)]
    protected Token $token;

    /** Années réellement ajoutées à l'âge réel, rendues au retrait (négatif : rajeunit). */
    #[Column(name: 'annees_age', type: Types::INTEGER, options: ['default' => 0])]
    protected int $anneesAge = 0;

    /** Années ajoutées à l'espérance de vie (négatif : la réduit). */
    #[Column(name: 'annees_esperance', type: Types::INTEGER, options: ['default' => 0])]
    protected int $anneesEsperance = 0;

    #[Column(type: Types::STRING, length: 255, nullable: true)]
    protected ?string $motif = null;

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
     * Set Personnage entity (many to one).
     */
    public function setPersonnage(?Personnage $personnage = null): static
    {
        $this->personnage = $personnage;

        return $this;
    }

    /**
     * Get Personnage entity (many to one).
     */
    public function getPersonnage(): Personnage
    {
        return $this->personnage;
    }

    /**
     * Set Token entity (many to one).
     */
    public function setToken(#[SensitiveParameter] ?Token $token = null): static
    {
        $this->token = $token;

        return $this;
    }

    /**
     * Get Token entity (many to one).
     */
    public function getToken(): Token
    {
        return $this->token;
    }

    /* public function __sleep()
     * {
     * return ['id', 'personnage_id', 'token_id'];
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

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function setMotif(?string $motif): static
    {
        $this->motif = $motif;

        return $this;
    }
}
