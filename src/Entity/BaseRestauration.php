<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\OneToMany;

#[ORM\Entity]
#[ORM\Table(name: 'restauration')]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'discr', type: 'string')]
#[ORM\DiscriminatorMap(['base' => 'BaseRestauration', 'extended' => 'Restauration'])]
abstract class BaseRestauration
{
    #[Id, Column(type: \Doctrine\DBAL\Types\Types::INTEGER), GeneratedValue(strategy: 'AUTO')]
    protected ?int $id = null;

    #[Column(type: \Doctrine\DBAL\Types\Types::STRING, length: 45)]
    protected ?string $label = null;

    #[Column(type: \Doctrine\DBAL\Types\Types::STRING, nullable: true)]
    protected ?string $description = null;

    /** Le participant reçoit un bon (ou une carte) à glisser dans son enveloppe. */
    #[Column(name: 'bon_enveloppe', type: \Doctrine\DBAL\Types\Types::BOOLEAN, options: ['default' => false])]
    protected bool $bonEnveloppe = false;

    /** @var Collection<int, ParticipantHasRestauration> */
    #[OneToMany(mappedBy: 'restauration', targetEntity: ParticipantHasRestauration::class, cascade: ['remove'])]
    #[JoinColumn(name: 'id', referencedColumnName: 'restauration_id', nullable: false)]
    protected Collection $participantHasRestaurations;

    public function __construct()
    {
        $this->participantHasRestaurations = new ArrayCollection();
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

    public function setBonEnveloppe(bool $bonEnveloppe): static
    {
        $this->bonEnveloppe = $bonEnveloppe;

        return $this;
    }

    public function isBonEnveloppe(): bool
    {
        return $this->bonEnveloppe;
    }

    /**
     * Add ParticipantHasRestauration entity to collection (one to many).
     */
    public function addParticipantHasRestauration(ParticipantHasRestauration $participantHasRestauration): static
    {
        $this->participantHasRestaurations[] = $participantHasRestauration;

        return $this;
    }

    /**
     * Remove ParticipantHasRestauration entity from collection (one to many).
     */
    public function removeParticipantHasRestauration(ParticipantHasRestauration $participantHasRestauration): static
    {
        $this->participantHasRestaurations->removeElement($participantHasRestauration);

        return $this;
    }

    /**
     * Get ParticipantHasRestauration entity collection (one to many).
     *
     * @return Collection<int, ParticipantHasRestauration>
     */
    public function getParticipantHasRestaurations(): Collection
    {
        return $this->participantHasRestaurations;
    }

    /* public function __sleep()
     * {
     * return ['id', 'label', 'description'];
     * } */
}
