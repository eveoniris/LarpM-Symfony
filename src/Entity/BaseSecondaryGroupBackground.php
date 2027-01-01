<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\VisibilityType;
use DateTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Background d'un groupe secondaire, sur le modèle des backgrounds de groupe.
 */
#[ORM\MappedSuperclass]
abstract class BaseSecondaryGroupBackground
{
    #[ORM\Id]
    #[ORM\Column(type: Types::INTEGER)]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    protected ?int $id = null;

    #[ORM\Column(name: 'titre', type: Types::STRING, length: 45)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 45)]
    protected string $titre = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    protected ?string $text = null;

    #[ORM\Column(type: Types::STRING, length: 45, nullable: true)]
    protected ?string $visibility = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    protected ?DateTime $creation_date = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    protected ?DateTime $update_date = null;

    #[ORM\ManyToOne(targetEntity: SecondaryGroup::class, inversedBy: 'backgrounds')]
    #[ORM\JoinColumn(name: 'secondary_group_id', referencedColumnName: 'id', nullable: false)]
    protected ?SecondaryGroup $secondaryGroup = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    protected ?User $user = null;

    #[ORM\ManyToOne(targetEntity: Gn::class)]
    #[ORM\JoinColumn(name: 'gn_id', referencedColumnName: 'id')]
    #[Assert\NotNull]
    protected ?Gn $gn = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function setTitre(?string $titre): self
    {
        $this->titre = $titre ?? '';

        return $this;
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    public function setText(?string $text): self
    {
        $this->text = $text;

        return $this;
    }

    public function getVisibility(): VisibilityType
    {
        return VisibilityType::tryFrom($this->visibility ?? VisibilityType::PRIVATE->value) ?? VisibilityType::PRIVATE;
    }

    public function setVisibility(string|VisibilityType|null $visibility): self
    {
        $this->visibility = $visibility instanceof VisibilityType ? $visibility->value : $visibility;

        return $this;
    }

    public function getCreationDate(): ?DateTime
    {
        return $this->creation_date;
    }

    public function setCreationDate(?DateTime $date): self
    {
        $this->creation_date = $date;

        return $this;
    }

    public function getUpdateDate(): ?DateTime
    {
        return $this->update_date;
    }

    public function setUpdateDate(?DateTime $date): self
    {
        $this->update_date = $date;

        return $this;
    }

    public function getSecondaryGroup(): ?SecondaryGroup
    {
        return $this->secondaryGroup;
    }

    public function setSecondaryGroup(?SecondaryGroup $secondaryGroup): self
    {
        $this->secondaryGroup = $secondaryGroup;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function getGn(): ?Gn
    {
        return $this->gn;
    }

    public function setGn(?Gn $gn): self
    {
        $this->gn = $gn;

        return $this;
    }
}
