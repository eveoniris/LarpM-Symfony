<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StockPanierRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Panier d'emprunt d'un utilisateur. Cycle de vie : En cours (panier en préparation)
 * -> Demandé (validé par l'emprunteur) -> Accepté (dossier d'emprunt créé) | Refusé | Annulé.
 */
#[ORM\Entity(repositoryClass: StockPanierRepository::class)]
#[ORM\Table]
#[ORM\UniqueConstraint(name: 'UNIQ_STOCK_PANIER_NUMERO_DEMANDE', columns: ['numero_demande'])]
class StockPanier
{
    public const STATUT_EN_COURS = 'En cours';
    public const STATUT_DEMANDE = 'Demandé';
    public const STATUT_ACCEPTE = 'Accepté';
    public const STATUT_REFUSE = 'Refusé';
    public const STATUT_ANNULE = 'Annulé';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $utilisateur = null;

    #[ORM\Column(length: 20)]
    private string $statut = self::STATUT_EN_COURS;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $numeroDemande = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateDemande = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $nomEmprunteur = null;

    /** Compte de la personne qui emprunte, si son nom est celui d'un compte : sert à savoir quand effacer ses coordonnées. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $emprunteur = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $adresse = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $telephone = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $pieceIdentite = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateRetourPrevue = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $memesRaisonEtLieu = true;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $raisonEmprunt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lieuUtilisation = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaire = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $motifRefus = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $traitePar = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateTraitement = null;

    #[ORM\ManyToOne]
    private ?StockEmprunt $emprunt = null;

    /**
     * @var Collection<int, StockPanierObjet>
     */
    #[ORM\OneToMany(targetEntity: StockPanierObjet::class, mappedBy: 'panier', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $lignes;

    public function __construct()
    {
        $this->dateCreation = new \DateTimeImmutable();
        $this->lignes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmprunteur(): ?User
    {
        return $this->emprunteur;
    }

    public function setEmprunteur(?User $emprunteur): static
    {
        $this->emprunteur = $emprunteur;

        return $this;
    }

    /**
     * Trace gardée dans log_action si la demande est supprimée : jamais les coordonnées de l'emprunteur.
     *
     * @return array<string, mixed>
     */
    public function toLog(): array
    {
        $objets = [];
        foreach ($this->lignes as $ligne) {
            $objets[(string) $ligne->getObjet()?->getNumero()] = $ligne->getQuantite();
        }

        return ['numero' => $this->numeroDemande, 'statut' => $this->statut, 'date_demande' => $this->dateDemande, 'date_traitement' => $this->dateTraitement, 'objets' => $objets];
    }

    public function getUtilisateur(): ?User
    {
        return $this->utilisateur;
    }

    public function setUtilisateur(User $utilisateur): static
    {
        $this->utilisateur = $utilisateur;

        return $this;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getNumeroDemande(): ?string
    {
        return $this->numeroDemande;
    }

    public function setNumeroDemande(?string $numeroDemande): static
    {
        $this->numeroDemande = $numeroDemande;

        return $this;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function getDateDemande(): ?\DateTimeImmutable
    {
        return $this->dateDemande;
    }

    public function setDateDemande(?\DateTimeImmutable $dateDemande): static
    {
        $this->dateDemande = $dateDemande;

        return $this;
    }

    public function getNomEmprunteur(): ?string
    {
        return $this->nomEmprunteur;
    }

    public function setNomEmprunteur(?string $nomEmprunteur): static
    {
        $this->nomEmprunteur = $nomEmprunteur;

        return $this;
    }

    public function getAdresse(): ?string
    {
        return $this->adresse;
    }

    public function setAdresse(?string $adresse): static
    {
        $this->adresse = $adresse;

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPieceIdentite(): ?string
    {
        return $this->pieceIdentite;
    }

    public function setPieceIdentite(?string $pieceIdentite): static
    {
        $this->pieceIdentite = $pieceIdentite;

        return $this;
    }

    public function getDateRetourPrevue(): ?\DateTimeImmutable
    {
        return $this->dateRetourPrevue;
    }

    public function setDateRetourPrevue(?\DateTimeImmutable $dateRetourPrevue): static
    {
        $this->dateRetourPrevue = $dateRetourPrevue;

        return $this;
    }

    public function isMemesRaisonEtLieu(): bool
    {
        return $this->memesRaisonEtLieu;
    }

    public function setMemesRaisonEtLieu(bool $memesRaisonEtLieu): static
    {
        $this->memesRaisonEtLieu = $memesRaisonEtLieu;

        return $this;
    }

    public function getRaisonEmprunt(): ?string
    {
        return $this->raisonEmprunt;
    }

    public function setRaisonEmprunt(?string $raisonEmprunt): static
    {
        $this->raisonEmprunt = $raisonEmprunt;

        return $this;
    }

    public function getLieuUtilisation(): ?string
    {
        return $this->lieuUtilisation;
    }

    public function setLieuUtilisation(?string $lieuUtilisation): static
    {
        $this->lieuUtilisation = $lieuUtilisation;

        return $this;
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function setCommentaire(?string $commentaire): static
    {
        $this->commentaire = $commentaire;

        return $this;
    }

    public function getMotifRefus(): ?string
    {
        return $this->motifRefus;
    }

    public function setMotifRefus(?string $motifRefus): static
    {
        $this->motifRefus = $motifRefus;

        return $this;
    }

    public function getTraitePar(): ?User
    {
        return $this->traitePar;
    }

    public function setTraitePar(?User $traitePar): static
    {
        $this->traitePar = $traitePar;

        return $this;
    }

    public function getDateTraitement(): ?\DateTimeImmutable
    {
        return $this->dateTraitement;
    }

    public function setDateTraitement(?\DateTimeImmutable $dateTraitement): static
    {
        $this->dateTraitement = $dateTraitement;

        return $this;
    }

    public function getEmprunt(): ?StockEmprunt
    {
        return $this->emprunt;
    }

    public function setEmprunt(?StockEmprunt $emprunt): static
    {
        $this->emprunt = $emprunt;

        return $this;
    }

    /**
     * @return Collection<int, StockPanierObjet>
     */
    public function getLignes(): Collection
    {
        return $this->lignes;
    }

    public function addLigne(StockPanierObjet $ligne): static
    {
        if (!$this->lignes->contains($ligne)) {
            $this->lignes->add($ligne);
            $ligne->setPanier($this);
        }

        return $this;
    }

    public function removeLigne(StockPanierObjet $ligne): static
    {
        $this->lignes->removeElement($ligne);

        return $this;
    }
}
