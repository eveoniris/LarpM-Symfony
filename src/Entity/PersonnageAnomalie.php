<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AnomalieType;
use App\Repository\PersonnageAnomalieRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Anomalie d'un personnage, recalculée par app:anomalies:calculer (une ligne par personnage et par type).
 * Constat seul : la table est entièrement remplacée à chaque calcul.
 */
#[ORM\Entity(repositoryClass: PersonnageAnomalieRepository::class)]
#[ORM\Table(name: 'personnage_anomalie')]
#[ORM\Index(name: 'idx_personnage_anomalie_code', columns: ['code'])]
class PersonnageAnomalie
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Personnage::class)]
    #[ORM\JoinColumn(name: 'personnage_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Personnage $personnage;

    #[ORM\Column(length: 10, enumType: AnomalieType::class)]
    private AnomalieType $code;

    #[ORM\Column(length: 255)]
    private string $detail;

    /** Valeur attendue (ex. XP calculée depuis l'historique), si l'anomalie en a une. */
    #[ORM\Column(nullable: true)]
    private ?int $attendu = null;

    /** Valeur constatée sur la fiche. */
    #[ORM\Column(nullable: true)]
    private ?int $reel = null;

    #[ORM\Column(name: 'calcule_le', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $calculeLe;

    public function __construct(Personnage $personnage, AnomalieType $code, string $detail, ?int $attendu = null, ?int $reel = null)
    {
        $this->personnage = $personnage;
        $this->code = $code;
        $this->detail = $detail;
        $this->attendu = $attendu;
        $this->reel = $reel;
        $this->calculeLe = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPersonnage(): Personnage
    {
        return $this->personnage;
    }

    public function getCode(): AnomalieType
    {
        return $this->code;
    }

    public function getDetail(): string
    {
        return $this->detail;
    }

    public function getAttendu(): ?int
    {
        return $this->attendu;
    }

    public function getReel(): ?int
    {
        return $this->reel;
    }

    public function getCalculeLe(): DateTimeImmutable
    {
        return $this->calculeLe;
    }
}
