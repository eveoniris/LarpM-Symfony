<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DemandeDonneesScenaristeRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Suivi du nettoyage demandé à un scénariste après un effacement de données personnelles.
 *
 * Une ligne par (demande, scénariste notifié). Le résumé reprend ce qui a été envoyé : personnages et groupes,
 * jamais de donnée sur la personne. Le scénariste coche « nettoyage fait » ; sans réponse après 14 jours,
 * un rappel unique lui est envoyé.
 */
#[ORM\Entity(repositoryClass: DemandeDonneesScenaristeRepository::class)]
#[ORM\Table(name: 'demande_donnees_scenariste')]
#[ORM\UniqueConstraint(name: 'uniq_demande_donnees_scenariste', columns: ['demande_id', 'scenariste_id'])]
class DemandeDonneesScenariste
{
    /** Délai sans réponse avant le rappel unique. */
    public const string DELAI_RAPPEL = 'P14D';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: DemandeDonnees::class)]
    #[ORM\JoinColumn(name: 'demande_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE', options: ['unsigned' => true])]
    private DemandeDonnees $demande;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'scenariste_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL', options: ['unsigned' => true])]
    private ?User $scenariste;

    /** « personnage(s) : #id nom ; groupe(s) : nom », tel qu'envoyé au scénariste. */
    #[ORM\Column(type: Types::TEXT)]
    private string $resume;

    #[ORM\Column(name: 'notifie_le', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $notifieLe;

    #[ORM\Column(name: 'nettoyage_fait_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $nettoyageFaitLe = null;

    #[ORM\Column(name: 'rappel_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $rappelLe = null;

    public function __construct(DemandeDonnees $demande, ?User $scenariste, string $resume, ?DateTimeImmutable $notifieLe = null)
    {
        $this->demande = $demande;
        $this->scenariste = $scenariste;
        $this->resume = $resume;
        $this->notifieLe = $notifieLe ?? new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDemande(): DemandeDonnees
    {
        return $this->demande;
    }

    public function getScenariste(): ?User
    {
        return $this->scenariste;
    }

    public function getResume(): string
    {
        return $this->resume;
    }

    public function getNotifieLe(): DateTimeImmutable
    {
        return $this->notifieLe;
    }

    public function getNettoyageFaitLe(): ?DateTimeImmutable
    {
        return $this->nettoyageFaitLe;
    }

    public function getRappelLe(): ?DateTimeImmutable
    {
        return $this->rappelLe;
    }

    public function estFait(): bool
    {
        return $this->nettoyageFaitLe instanceof DateTimeImmutable;
    }

    public function marquerFait(?DateTimeImmutable $now = null): static
    {
        $this->nettoyageFaitLe ??= $now ?? new DateTimeImmutable();

        return $this;
    }

    /** Nouveaux personnages signalés pour la même demande : le nettoyage est à refaire, le rappel redevient possible. */
    public function completer(string $resume, ?DateTimeImmutable $now = null): static
    {
        $this->resume = $resume;
        $this->notifieLe = $now ?? new DateTimeImmutable();
        $this->nettoyageFaitLe = null;
        $this->rappelLe = null;

        return $this;
    }

    public function marquerRappele(?DateTimeImmutable $now = null): static
    {
        $this->rappelLe ??= $now ?? new DateTimeImmutable();

        return $this;
    }
}
