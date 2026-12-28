<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StatistiqueArchiveRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Chiffres du tableau de bord d'un GN, figés par un administrateur (une archive par GN).
 */
#[ORM\Entity(repositoryClass: StatistiqueArchiveRepository::class)]
#[ORM\Table(name: 'statistique_archive')]
#[ORM\UniqueConstraint(name: 'uniq_statistique_archive_gn', columns: ['gn_id'])]
class StatistiqueArchive
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Gn::class)]
    #[ORM\JoinColumn(name: 'gn_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Gn $gn;

    #[ORM\Column(name: 'fige_le', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $figeLe;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $donnees = [];

    public function __construct(Gn $gn)
    {
        $this->gn = $gn;
        $this->figeLe = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGn(): Gn
    {
        return $this->gn;
    }

    public function getFigeLe(): DateTimeImmutable
    {
        return $this->figeLe;
    }

    /** @return array<string, mixed> */
    public function getDonnees(): array
    {
        return $this->donnees;
    }

    /** @param array<string, mixed> $donnees */
    public function figer(array $donnees, ?DateTimeImmutable $date = null): self
    {
        $this->donnees = $donnees;
        $this->figeLe = $date ?? new DateTimeImmutable();

        return $this;
    }

    /**
     * Figés après le dernier jour du GN, les chiffres reflètent l'état des personnages à la date du gel.
     */
    public function isApproximative(): bool
    {
        $dateFin = $this->gn->getDateFin();

        return null !== $dateFin && $this->figeLe->format('Y-m-d') > $dateFin->format('Y-m-d');
    }
}
