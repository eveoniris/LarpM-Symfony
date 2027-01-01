<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StockEmpruntRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StockEmpruntRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_STOCK_EMPRUNT_NUMERO_DOSSIER', columns: ['numero_dossier'])]
class StockEmprunt
{
    /** Moyens de paiement de la caution. */
    public const array MODES_PAIEMENT = ['Espèces', 'Chèque', 'Virement'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30, nullable: false)]
    private ?string $numeroDossier = null;

    #[ORM\Column(length: 150, nullable: false)]
    private ?string $nomEmprunteur = null;

    /** Compte de la personne qui emprunte, si son nom est celui d'un compte : sert à savoir quand effacer ses coordonnées. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $emprunteur = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $adresse = null;

    #[ORM\Column(length: 30, nullable: false)]
    private ?string $telephone = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $pieceIdentite = null;

    #[ORM\Column(type: Types::TEXT, nullable: false)]
    private ?string $raisonEmprunt = null;

    #[ORM\Column(type: Types::TEXT, nullable: false)]
    private ?string $lieuUtilisation = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: false)]
    private ?\DateTimeImmutable $dateEmprunt = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateRetourPrevue = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateRetourEffective = null;

    /** Départ du délai d'effacement des coordonnées (après la fin d'un éventuel litige). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateCloture = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: false)]
    private string $montantCaution = '0.00';

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $modePaiementCaution = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $cautionRendue = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $montantRetenu = null;

    #[ORM\Column(length: 30, nullable: false)]
    private ?string $statutDossier = null;

    // Responsable obligatoire lors de la sortie du matériel.
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $responsablePretSortie = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaire = null;

    /**
     * @var Collection<int, StockEmpruntObjet>
     */
    #[ORM\OneToMany(targetEntity: StockEmpruntObjet::class, mappedBy: 'emprunt')]
    private Collection $stockEmpruntObjets;

    /**
     * @var Collection<int, StockRetour>
     */
    #[ORM\OneToMany(targetEntity: StockRetour::class, mappedBy: 'emprunt')]
    private Collection $stockRetours;

    public function __construct()
    {
        $this->stockEmpruntObjets = new ArrayCollection();
        $this->stockRetours = new ArrayCollection();
        $this->dateEmprunt = new \DateTimeImmutable();
        $this->montantCaution = '0.00';
        $this->statutDossier = 'En cours';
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

    public function getDateCloture(): ?\DateTimeImmutable
    {
        return $this->dateCloture;
    }

    /**
     * Trace gardée dans log_action si le dossier est supprimé : jamais les coordonnées de l'emprunteur.
     *
     * @return array<string, mixed>
     */
    public function toLog(): array
    {
        $objets = [];
        foreach ($this->stockEmpruntObjets as $ligne) {
            $objets[(string) $ligne->getObjet()?->getNumero()] = $ligne->getQuantiteEmpruntee();
        }

        return ['numero' => $this->numeroDossier, 'statut' => $this->statutDossier, 'date_emprunt' => $this->dateEmprunt, 'date_cloture' => $this->dateCloture, 'objets' => $objets];
    }

    public function getNumeroDossier(): ?string
    {
        return $this->numeroDossier;
    }

    public function setNumeroDossier(string $numeroDossier): static
    {
        if (trim($numeroDossier) === '') {
            throw new \InvalidArgumentException('Le numéro de dossier est obligatoire.');
        }

        $this->numeroDossier = $numeroDossier;

        return $this;
    }

    public function getNomEmprunteur(): ?string
    {
        return $this->nomEmprunteur;
    }

    public function setNomEmprunteur(string $nomEmprunteur): static
    {
        if (trim($nomEmprunteur) === '') {
            throw new \InvalidArgumentException('Le nom de l’emprunteur est obligatoire.');
        }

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

    public function setTelephone(string $telephone): static
    {
        if (trim($telephone) === '') {
            throw new \InvalidArgumentException('Le téléphone de l’emprunteur est obligatoire.');
        }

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

    public function getRaisonEmprunt(): ?string
    {
        return $this->raisonEmprunt;
    }

    public function setRaisonEmprunt(string $raisonEmprunt): static
    {
        if (trim($raisonEmprunt) === '') {
            throw new \InvalidArgumentException('La raison de l’emprunt est obligatoire.');
        }

        $this->raisonEmprunt = $raisonEmprunt;

        return $this;
    }

    public function getLieuUtilisation(): ?string
    {
        return $this->lieuUtilisation;
    }

    public function setLieuUtilisation(string $lieuUtilisation): static
    {
        if (trim($lieuUtilisation) === '') {
            throw new \InvalidArgumentException('Le lieu d’utilisation est obligatoire.');
        }

        $this->lieuUtilisation = $lieuUtilisation;

        return $this;
    }

    public function getDateEmprunt(): ?\DateTimeImmutable
    {
        return $this->dateEmprunt;
    }

    public function setDateEmprunt(
        \DateTimeImmutable $dateEmprunt,
    ): static {
        if ($this->dateRetourPrevue !== null && $this->dateRetourPrevue < $dateEmprunt) {
            throw new \InvalidArgumentException('La date d’emprunt ne peut pas être postérieure à la date de retour prévue.');
        }

        if ($this->dateRetourEffective !== null && $this->dateRetourEffective < $dateEmprunt) {
            throw new \InvalidArgumentException('La date d’emprunt ne peut pas être postérieure à la date de retour effective.');
        }

        $this->dateEmprunt = $dateEmprunt;

        return $this;
    }

    public function getDateRetourPrevue(): ?\DateTimeImmutable
    {
        return $this->dateRetourPrevue;
    }

    public function setDateRetourPrevue(
        ?\DateTimeImmutable $dateRetourPrevue,
    ): static {
        if ($dateRetourPrevue !== null && $this->dateEmprunt !== null && $dateRetourPrevue < $this->dateEmprunt) {
            throw new \InvalidArgumentException('La date de retour prévue ne peut pas être antérieure à la date d’emprunt.');
        }

        $this->dateRetourPrevue = $dateRetourPrevue;

        return $this;
    }

    public function getDateRetourEffective(): ?\DateTimeImmutable
    {
        return $this->dateRetourEffective;
    }

    public function setDateRetourEffective(
        ?\DateTimeImmutable $dateRetourEffective,
    ): static {
        if ($dateRetourEffective !== null && $this->dateEmprunt !== null && $dateRetourEffective < $this->dateEmprunt) {
            throw new \InvalidArgumentException('La date de retour effective ne peut pas être antérieure à la date d’emprunt.');
        }

        $this->dateRetourEffective = $dateRetourEffective;

        return $this;
    }

    public function getMontantCaution(): ?string
    {
        return $this->montantCaution;
    }

    public function setMontantCaution(string $montantCaution): static
    {
        if (!is_numeric($montantCaution) || (float) $montantCaution < 0) {
            throw new \InvalidArgumentException('Le montant de la caution doit être un nombre positif ou nul.');
        }

        if ($this->montantRetenu !== null && (float) $this->montantRetenu > (float) $montantCaution) {
            throw new \InvalidArgumentException('Le montant de la caution ne peut pas être inférieur au montant retenu.');
        }

        $this->montantCaution = number_format((float) $montantCaution, 2, '.', '');

        $this->mettreAJourStatutCaution();

        return $this;
    }

    public function getModePaiementCaution(): ?string
    {
        return $this->modePaiementCaution;
    }

    public function setModePaiementCaution(
        ?string $modePaiementCaution,
    ): static {
        if ($modePaiementCaution !== null && !in_array($modePaiementCaution, self::MODES_PAIEMENT, true)) {
            throw new \InvalidArgumentException('Le mode de paiement de la caution est invalide.');
        }

        $this->modePaiementCaution = $modePaiementCaution;

        return $this;
    }

    public function getCautionRendue(): ?string
    {
        return $this->cautionRendue;
    }

    public function getMontantRetenu(): ?string
    {
        return $this->montantRetenu;
    }

    public function setMontantRetenu(?string $montantRetenu): static
    {
        if ($montantRetenu !== null) {
            if (!is_numeric($montantRetenu) || (float) $montantRetenu < 0) {
                throw new \InvalidArgumentException('Le montant retenu doit être un nombre positif ou nul.');
            }

            if ((float) $montantRetenu > (float) $this->montantCaution) {
                throw new \InvalidArgumentException('Le montant retenu ne peut pas dépasser la caution initiale.');
            }

            $montantRetenu = number_format((float) $montantRetenu, 2, '.', '');
        }

        $this->montantRetenu = $montantRetenu;
        $this->mettreAJourStatutCaution();

        return $this;
    }

    /**
     * Met à jour automatiquement le statut de restitution de la caution.
     */
    private function mettreAJourStatutCaution(): void
    {
        if ($this->montantRetenu === null) {
            $this->cautionRendue = null;
            return;
        }

        $caution = (float) $this->montantCaution;
        $retenu = (float) $this->montantRetenu;

        if ($retenu == 0.0) {
            $this->cautionRendue = 'Oui';
        } elseif ($retenu < $caution) {
            $this->cautionRendue = 'Partielle';
        } else {
            $this->cautionRendue = 'Non';
        }
    }

    public function getStatutDossier(): ?string
    {
        return $this->statutDossier;
    }

    public function setStatutDossier(string $statutDossier): static
    {
        $statutsAutorises = [
            'En cours',
            'Clôturé',
            'En retard',
            'Litige',
        ];

        if (!in_array($statutDossier, $statutsAutorises, true)) {
            throw new \InvalidArgumentException('Le statut du dossier est invalide.');
        }

        if ($statutDossier === 'Clôturé') {
            if ($this->stockEmpruntObjets->isEmpty()) {
                throw new \InvalidArgumentException('Impossible de clôturer un dossier sans objet.');
            }

            if (!$this->isEntierementRestitue()) {
                throw new \InvalidArgumentException('Impossible de clôturer le dossier : du matériel reste à restituer.');
            }
            $this->dateCloture ??= new \DateTimeImmutable('today');
        }

        $this->statutDossier = $statutDossier;

        return $this;
    }

    public function getResponsablePretSortie(): ?User
    {
        return $this->responsablePretSortie;
    }

    public function setResponsablePretSortie(
        User $responsablePretSortie,
    ): static {
        $this->responsablePretSortie = $responsablePretSortie;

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

    /**
     * @return Collection<int, StockEmpruntObjet>
     */
    public function getStockEmpruntObjets(): Collection
    {
        return $this->stockEmpruntObjets;
    }

    /**
     * Vérifie si tous les objets du dossier ont été restitués.
     */
    public function isEntierementRestitue(): bool
    {
        if ($this->stockEmpruntObjets->isEmpty()) {
            return false;
        }

        foreach ($this->stockEmpruntObjets as $ligne) {
            if ($ligne->getQuantiteRestante() > 0) {
                return false;
            }
        }

        return true;
    }

    public function addStockEmpruntObjet(
        StockEmpruntObjet $stockEmpruntObjet,
    ): static {
        if (!$this->stockEmpruntObjets->contains($stockEmpruntObjet)) {
            $this->stockEmpruntObjets->add($stockEmpruntObjet);
            $stockEmpruntObjet->setEmprunt($this);
        }

        return $this;
    }

    public function removeStockEmpruntObjet(
        StockEmpruntObjet $stockEmpruntObjet,
    ): static {
        // On conserve la ligne pour préserver l'historique des emprunts.
        return $this;
    }

    /**
     * @return Collection<int, StockRetour>
     */
    public function getStockRetours(): Collection
    {
        return $this->stockRetours;
    }

    public function addStockRetour(StockRetour $stockRetour): static
    {
        if (!$this->stockRetours->contains($stockRetour)) {
            $this->stockRetours->add($stockRetour);
            $stockRetour->setEmprunt($this);
        }

        return $this;
    }

    public function removeStockRetour(StockRetour $stockRetour): static
    {
        // On conserve les retours pour préserver l'historique.
        return $this;
    }

    #[ORM\Column(options: ['default' => true])]
    private bool $memesRaisonEtLieu = true;

    public function isMemesRaisonEtLieu(): bool
    {
        return $this->memesRaisonEtLieu;
    }

    public function setMemesRaisonEtLieu(bool $memesRaisonEtLieu): static
    {
        $this->memesRaisonEtLieu = $memesRaisonEtLieu;

        return $this;
    }

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $responsableSortieNom = null;

    public function getResponsableSortieNom(): ?string
    {
        return $this->responsableSortieNom;
    }

    public function setResponsableSortieNom(?string $responsableSortieNom): static
    {
        $this->responsableSortieNom = $responsableSortieNom;

        return $this;
    }
}
