<?php

declare(strict_types=1);

namespace App\Entity;

use DateTime;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;

#[ORM\Entity]
#[ORM\Table(name: 'experience_usage')]
#[ORM\Index(columns: ['competence_id'], name: 'fk_experience_usage_competence1_idx')]
#[ORM\Index(columns: ['competence_id'], name: 'fk_experience_usage_personnage1_idx')]
#[ORM\Index(columns: ['personnage_donataire_id'], name: 'fk_experience_usage_donataire_idx')]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'discr', type: 'string')]
#[ORM\DiscriminatorMap(['base' => 'BaseExperienceUsage', 'extended' => 'ExperienceUsage'])]
abstract class BaseExperienceUsage
{
    #[Id, Column(type: Types::INTEGER), GeneratedValue(strategy: 'AUTO')]
    protected ?int $id = null;

    #[Column(type: Types::DATETIME_MUTABLE)]
    protected DateTime $operation_date;

    #[Column(type: Types::INTEGER)]
    protected int $xp_use;

    /** Libellé d'un usage sans compétence (report d'XP à la mort), null pour un achat de compétence. */
    #[Column(type: Types::STRING, length: 100, nullable: true)]
    protected ?string $explanation = null;

    /** Null pour un usage qui n'achète pas de compétence (XP vidé par un report à la mort). */
    #[ManyToOne(targetEntity: Competence::class, inversedBy: 'experienceUsages')]
    #[JoinColumn(name: 'competence_id', referencedColumnName: 'id', nullable: true)]
    protected ?Competence $competence = null;

    /** Personnage qui a reçu le bonus quand cet usage vide l'XP d'un mort (report d'XP). */
    #[ManyToOne(targetEntity: Personnage::class)]
    #[JoinColumn(name: 'personnage_donataire_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Personnage $personnageDonataire = null;

    #[ManyToOne(targetEntity: Personnage::class, inversedBy: 'experienceUsages')]
    #[JoinColumn(name: 'personnage_id', referencedColumnName: 'id', nullable: false)]
    protected Personnage $personnage;

    /** Suppression logique : achat annulé, la ligne reste visible mais ne compte plus */
    #[Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    protected ?DateTimeInterface $deleted_at = null;

    public function setId(int $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setOperationDate(DateTime $operation_date): static
    {
        $this->operation_date = $operation_date;

        return $this;
    }

    public function getOperationDate(): DateTime
    {
        return $this->operation_date;
    }

    public function setXpUse(int $xp_use): static
    {
        $this->xp_use = $xp_use;

        return $this;
    }

    public function getXpUse(): int
    {
        return $this->xp_use;
    }

    public function setCompetence(?Competence $competence = null): static
    {
        $this->competence = $competence;

        return $this;
    }

    public function getCompetence(): ?Competence
    {
        return $this->competence;
    }

    public function setExplanation(?string $explanation): static
    {
        $this->explanation = null === $explanation ? null : mb_strcut($explanation, start: 0, length: 100);

        return $this;
    }

    public function getExplanation(): ?string
    {
        return $this->explanation;
    }

    public function setPersonnageDonataire(?Personnage $personnageDonataire): static
    {
        $this->personnageDonataire = $personnageDonataire;

        return $this;
    }

    public function getPersonnageDonataire(): ?Personnage
    {
        return $this->personnageDonataire;
    }

    /** Libellé affiché dans les historiques : la compétence achetée, sinon l'explication de l'usage. */
    public function getLibelle(): string
    {
        return $this->competence?->getLabel() ?? $this->explanation ?? 'Usage sans compétence';
    }

    public function setPersonnage(?Personnage $personnage = null): static
    {
        $this->personnage = $personnage;

        return $this;
    }

    public function getPersonnage(): Personnage
    {
        return $this->personnage;
    }

    public function setDeletedAt(?DateTimeInterface $deletedAt): static
    {
        $this->deleted_at = $deletedAt;

        return $this;
    }

    public function getDeletedAt(): ?DateTimeInterface
    {
        return $this->deleted_at;
    }

    /* public function __sleep()
     * {
     * return ['id', 'operation_date', 'xp_use', 'competence_id', 'personnage_id'];
     * } */
}
