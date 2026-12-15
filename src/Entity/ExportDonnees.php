<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ExportDonneesRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Archive zip des données d'une personne, téléchargeable par lien temporaire.
 *
 * Le lien contient un jeton aléatoire ; seule son empreinte (sha256) est stockée.
 * Le fichier est supprimé à l'expiration ou à la révocation.
 */
#[ORM\Entity(repositoryClass: ExportDonneesRepository::class)]
#[ORM\Table(name: 'export_donnees')]
#[ORM\UniqueConstraint(name: 'uniq_export_donnees_token', columns: ['token_hash'])]
#[ORM\Index(name: 'idx_export_donnees_expire', columns: ['expire_le'])]
class ExportDonnees
{
    public const int JOURS_MIN = 1;
    public const int JOURS_MAX = 30;
    public const int JOURS_DEFAUT = 7;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: DemandeDonnees::class)]
    #[ORM\JoinColumn(name: 'demande_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE', options: ['unsigned' => true])]
    private DemandeDonnees $demande;

    #[ORM\Column(name: 'token_hash', length: 64)]
    private string $tokenHash;

    /** Chemin du zip relatif au dossier des exports, vide une fois le fichier supprimé. */
    #[ORM\Column(length: 255)]
    private string $fichier;

    #[ORM\Column(name: 'cree_le', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $creeLe;

    #[ORM\Column(name: 'expire_le', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $expireLe;

    #[ORM\Column(name: 'revoque_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $revoqueLe = null;

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    private int $telechargements = 0;

    #[ORM\Column(name: 'dernier_telechargement_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $dernierTelechargementLe = null;

    public function __construct(
        DemandeDonnees $demande,
        string $tokenHash,
        string $fichier,
        int $jours = self::JOURS_DEFAUT,
        ?DateTimeImmutable $now = null,
    ) {
        $this->demande = $demande;
        $this->tokenHash = $tokenHash;
        $this->fichier = $fichier;
        $this->creeLe = $now ?? new DateTimeImmutable();
        $jours = max(self::JOURS_MIN, min(self::JOURS_MAX, $jours));
        $this->expireLe = $this->creeLe->add(new DateInterval(sprintf('P%dD', $jours)));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDemande(): DemandeDonnees
    {
        return $this->demande;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function getCreeLe(): DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getExpireLe(): DateTimeImmutable
    {
        return $this->expireLe;
    }

    public function getRevoqueLe(): ?DateTimeImmutable
    {
        return $this->revoqueLe;
    }

    public function getTelechargements(): int
    {
        return $this->telechargements;
    }

    public function getDernierTelechargementLe(): ?DateTimeImmutable
    {
        return $this->dernierTelechargementLe;
    }

    /** Lien utilisable : ni expiré, ni révoqué, fichier encore présent. */
    public function estValide(?DateTimeImmutable $now = null): bool
    {
        return !$this->revoqueLe instanceof DateTimeImmutable && '' !== $this->fichier && ($now ?? new DateTimeImmutable()) < $this->expireLe;
    }

    public function marquerTelecharge(?DateTimeImmutable $now = null): static
    {
        ++$this->telechargements;
        $this->dernierTelechargementLe = $now ?? new DateTimeImmutable();

        return $this;
    }

    /** Invalide le lien (révocation par la personne ou purge) : le fichier doit être supprimé par l'appelant. */
    public function invalider(?DateTimeImmutable $now = null): static
    {
        $this->revoqueLe ??= $now ?? new DateTimeImmutable();
        $this->fichier = '';

        return $this;
    }
}
