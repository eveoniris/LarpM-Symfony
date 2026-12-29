<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use App\Repository\DemandeDonneesRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Registre des demandes de données personnelles (RGPD).
 *
 * Preuve de conformité : la ligne survit à l'anonymisation du compte (user en SET NULL)
 * et ne contient AUCUNE donnée personnelle en clair, seulement un identifiant pseudonymisé.
 * Le numéro de demande est l'id (voir getReference()).
 */
#[ORM\Entity(repositoryClass: DemandeDonneesRepository::class)]
#[ORM\Table(name: 'demande_donnees')]
#[ORM\Index(name: 'idx_demande_donnees_statut', columns: ['statut'])]
#[ORM\Index(name: 'idx_demande_donnees_echeance', columns: ['echeance_le'])]
#[ORM\Index(name: 'idx_demande_donnees_relance', columns: ['relance_le'])]
// @mago-expect lint:too-many-properties
// @mago-expect lint:too-many-methods
// @mago-expect lint:cyclomatic-complexity
class DemandeDonnees
{
    /** Délai de réponse légal : 1 mois. */
    public const string DELAI_REPONSE = 'P1M';

    /** Délai de rétractation retenu après confirmation. */
    public const string DELAI_RETRACTATION = 'PT24H';

    /** Délai laissé à la personne pour confirmer : c'est aussi la validité du lien envoyé par mail. */
    public const string DELAI_CONFIRMATION = 'PT48H';

    /** Sans réponse de la personne sous ce délai, un bloc suspendu est anonymisé. */
    public const string DELAI_RELANCE = 'P7D';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL', options: ['unsigned' => true])]
    private ?User $user = null;

    /** Hash (HMAC) de l'email, jamais l'email en clair. */
    #[ORM\Column(name: 'identifiant_pseudonyme', length: 64)]
    private string $identifiantPseudonyme;

    #[ORM\Column(length: 30, enumType: DemandeDonneesType::class)]
    private DemandeDonneesType $type;

    #[ORM\Column(length: 30, enumType: DemandeDonneesStatut::class)]
    private DemandeDonneesStatut $statut = DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION;

    /**
     * Options cochées par la personne (blocs et choix par personnage).
     *
     * @var array<string, mixed>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $perimetre = [];

    #[ORM\Column(name: 'demandee_le', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $demandeeLe;

    #[ORM\Column(name: 'confirmee_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $confirmeeLe = null;

    #[ORM\Column(name: 'echeance_le', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $echeanceLe;

    #[ORM\Column(name: 'executee_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $executeeLe = null;

    /** Date de la prochaine relance quand la demande ou un bloc est suspendu. */
    #[ORM\Column(name: 'relance_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $relanceLe = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'traitee_par_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL', options: ['unsigned' => true])]
    private ?User $traiteePar = null;

    #[ORM\Column(name: 'motif_refus', type: Types::TEXT, nullable: true)]
    private ?string $motifRefus = null;

    /**
     * Rapport d'exécution : par bloc, supprimé / anonymisé / conservé / en attente, avec la raison.
     *
     * @var list<array{bloc: string, statut: string, detail: string, raison: string}>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $rapport = null;

    public function __construct(
        DemandeDonneesType $type,
        string $identifiantPseudonyme,
        ?User $user = null,
        ?DateTimeImmutable $demandeeLe = null,
    ) {
        $this->type = $type;
        $this->identifiantPseudonyme = $identifiantPseudonyme;
        $this->user = $user;
        $this->demandeeLe = $demandeeLe ?? new DateTimeImmutable();
        $this->echeanceLe = $this->demandeeLe->add(new DateInterval(self::DELAI_REPONSE));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** Numéro de demande communiqué à la personne (ex. DD-000042). */
    public function getReference(): string
    {
        return sprintf('DD-%06d', $this->id ?? 0);
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getIdentifiantPseudonyme(): string
    {
        return $this->identifiantPseudonyme;
    }

    public function getType(): DemandeDonneesType
    {
        return $this->type;
    }

    public function getStatut(): DemandeDonneesStatut
    {
        return $this->statut;
    }

    /** @return array<string, mixed> */
    public function getPerimetre(): array
    {
        return $this->perimetre;
    }

    /** @param array<string, mixed> $perimetre */
    public function setPerimetre(array $perimetre): static
    {
        $this->perimetre = $perimetre;

        return $this;
    }

    public function getDemandeeLe(): DateTimeImmutable
    {
        return $this->demandeeLe;
    }

    public function getConfirmeeLe(): ?DateTimeImmutable
    {
        return $this->confirmeeLe;
    }

    public function getEcheanceLe(): DateTimeImmutable
    {
        return $this->echeanceLe;
    }

    public function getExecuteeLe(): ?DateTimeImmutable
    {
        return $this->executeeLe;
    }

    public function getRelanceLe(): ?DateTimeImmutable
    {
        return $this->relanceLe;
    }

    public function getTraiteePar(): ?User
    {
        return $this->traiteePar;
    }

    public function getMotifRefus(): ?string
    {
        return $this->motifRefus;
    }

    /** @return list<array{bloc: string, statut: string, detail: string, raison: string}>|null */
    public function getRapport(): ?array
    {
        return $this->rapport;
    }

    /** @param list<array{bloc: string, statut: string, detail: string, raison: string}>|null $rapport */
    public function setRapport(?array $rapport): static
    {
        $this->rapport = $rapport;

        return $this;
    }

    /** La personne a cliqué sur le lien reçu par mail. */
    public function confirmer(?DateTimeImmutable $now = null): static
    {
        $this->exigerStatut(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION);
        $this->confirmeeLe = $now ?? new DateTimeImmutable();
        $this->statut = DemandeDonneesStatut::CONFIRMEE;

        return $this;
    }

    /** Mémorise le dernier mail de confirmation parti, d'où court le délai de réponse. */
    public function noterEnvoiConfirmation(?DateTimeImmutable $now = null): static
    {
        $this->perimetre['confirmation_envoyee_le'] = ($now ?? new DateTimeImmutable())->format(\DateTimeInterface::ATOM);

        return $this;
    }

    /** Fin du délai de réponse au dernier mail de confirmation (null si aucun envoi n'est enregistré : rien à lancer). */
    public function getFinDelaiConfirmation(): ?DateTimeImmutable
    {
        $envoi = $this->perimetre['confirmation_envoyee_le'] ?? null;

        return is_string($envoi) ? (new DateTimeImmutable($envoi))->add(new DateInterval(self::DELAI_CONFIRMATION)) : null;
    }

    /** Effacement demandé, resté sans réponse au-delà du délai : l'administration peut le lancer. */
    public function peutEtreValideeSansReponse(?DateTimeImmutable $now = null): bool
    {
        return (
            DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION === $this->statut
            && in_array($this->type, [DemandeDonneesType::EFFACEMENT_PARTIEL, DemandeDonneesType::EFFACEMENT_TOTAL], true)
            && $this->user instanceof User
            && null !== ($fin = $this->getFinDelaiConfirmation())
            && ($now ?? new DateTimeImmutable()) > $fin
        );
    }

    /** L'administration lance l'effacement faute de réponse : le délai de rétractation court à partir de là. */
    public function validerSansReponse(?DateTimeImmutable $now = null): static
    {
        $now ??= new DateTimeImmutable();
        if (!$this->peutEtreValideeSansReponse($now)) {
            throw new \LogicException(sprintf('La demande %s ne peut pas être lancée sans réponse de la personne.', $this->getReference()));
        }
        $this->confirmeeLe = $now;
        $this->statut = DemandeDonneesStatut::CONFIRMEE;
        $this->perimetre['sans_reponse'] = true;

        return $this;
    }

    public function estValideeSansReponse(): bool
    {
        return true === ($this->perimetre['sans_reponse'] ?? false);
    }

    /** Date à partir de laquelle l'exécution est possible (fin du délai de rétractation). */
    public function getExecutableApres(): ?DateTimeImmutable
    {
        if (!$this->confirmeeLe instanceof DateTimeImmutable) {
            return null;
        }

        // Un export seul n'a pas de délai de rétractation.
        if (DemandeDonneesType::EXPORT === $this->type) {
            return $this->confirmeeLe;
        }

        return $this->confirmeeLe->add(new DateInterval(self::DELAI_RETRACTATION));
    }

    public function peutEtreExecutee(?DateTimeImmutable $now = null): bool
    {
        $apres = $this->getExecutableApres();

        return DemandeDonneesStatut::CONFIRMEE === $this->statut && $apres instanceof DateTimeImmutable && ($now ?? new DateTimeImmutable()) >= $apres;
    }

    public function passerEnValidation(): static
    {
        $this->exigerStatut(DemandeDonneesStatut::CONFIRMEE, DemandeDonneesStatut::SUSPENDUE);
        $this->statut = DemandeDonneesStatut::EN_COURS_VALIDATION;
        $this->relanceLe = null;

        return $this;
    }

    /** Bloque la demande (participation à venir, héritier) et programme la relance. */
    public function suspendre(?DateTimeImmutable $now = null): static
    {
        $this->exigerStatut(DemandeDonneesStatut::CONFIRMEE, DemandeDonneesStatut::EN_COURS_VALIDATION, DemandeDonneesStatut::SUSPENDUE);
        $this->statut = DemandeDonneesStatut::SUSPENDUE;
        $this->relanceLe = ($now ?? new DateTimeImmutable())->add(new DateInterval(self::DELAI_RELANCE));

        return $this;
    }

    /** Avance la relance à maintenant (action admin) : le prochain traitement reprend la demande suspendue. */
    public function relancerMaintenant(?DateTimeImmutable $now = null): static
    {
        $this->exigerStatut(DemandeDonneesStatut::SUSPENDUE);
        $this->relanceLe = $now ?? new DateTimeImmutable();

        return $this;
    }

    public function marquerExecutee(bool $partiellement, ?User $par = null, ?DateTimeImmutable $now = null): static
    {
        $this->exigerStatut(DemandeDonneesStatut::CONFIRMEE, DemandeDonneesStatut::EN_COURS_VALIDATION, DemandeDonneesStatut::SUSPENDUE);
        $this->statut = $partiellement ? DemandeDonneesStatut::EXECUTEE_PARTIELLEMENT : DemandeDonneesStatut::EXECUTEE;
        $this->executeeLe = $now ?? new DateTimeImmutable();
        $this->traiteePar = $par;
        $this->relanceLe = null;

        return $this;
    }

    public function refuser(string $motif, ?User $par = null): static
    {
        $this->exigerNonTerminee();
        $this->statut = DemandeDonneesStatut::REFUSEE;
        $this->motifRefus = $motif;
        $this->traiteePar = $par;
        $this->relanceLe = null;

        return $this;
    }

    public function annuler(): static
    {
        $this->exigerNonTerminee();
        $this->statut = DemandeDonneesStatut::ANNULEE;
        $this->relanceLe = null;

        return $this;
    }

    /** Vrai si la demande est suspendue et que sa date de relance est atteinte. */
    public function estARelancer(?DateTimeImmutable $now = null): bool
    {
        return DemandeDonneesStatut::SUSPENDUE === $this->statut && $this->relanceLe instanceof DateTimeImmutable && ($now ?? new DateTimeImmutable()) >= $this->relanceLe;
    }

    private function exigerNonTerminee(): void
    {
        if ($this->statut->estTerminee()) {
            throw new \LogicException(sprintf('La demande %s est déjà terminée (%s).', $this->getReference(), $this->statut->value));
        }
    }

    private function exigerStatut(DemandeDonneesStatut ...$autorises): void
    {
        if (!in_array($this->statut, $autorises, true)) {
            throw new \LogicException(sprintf('Transition impossible depuis le statut %s.', $this->statut->value));
        }
    }
}
