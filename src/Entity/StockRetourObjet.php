<?php

namespace App\Entity;

use App\Repository\StockRetourObjetRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StockRetourObjetRepository::class)]
class StockRetourObjet
{
    private const ETATS_AUTORISES = [
        'Bon état',
        'Abîmé réparable',
        'Vendu',
        'Détruit',
        'Perdu',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'stockRetourObjets')]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockEmpruntObjet $empruntObjet = null;

    #[ORM\Column]
    private ?int $quantite = null;

    #[ORM\Column(length: 30)]
    private ?string $etatReception = null;

    #[ORM\ManyToOne(inversedBy: 'stockRetourObjets')]
    #[ORM\JoinColumn(nullable: false)]
    private ?StockRetour $retour = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaire = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmpruntObjet(): ?StockEmpruntObjet
    {
        return $this->empruntObjet;
    }

    public function setEmpruntObjet(StockEmpruntObjet $empruntObjet): static
    {
        $this->empruntObjet = $empruntObjet;

        return $this;
    }

    public function getQuantite(): ?int
    {
        return $this->quantite;
    }

    public function setQuantite(int $quantite): static
    {
        if ($quantite <= 0) {
            throw new \InvalidArgumentException(
                'La quantité restituée doit être supérieure à zéro.'
            );
        }

        $this->quantite = $quantite;

        return $this;
    }

    public function getEtatReception(): ?string
    {
        return $this->etatReception;
    }

    public function setEtatReception(string $etatReception): static
    {
        if (!in_array($etatReception, self::ETATS_AUTORISES, true)) {
            throw new \InvalidArgumentException(
                'L’état de réception indiqué n’est pas autorisé.'
            );
        }

        $this->etatReception = $etatReception;

        return $this;
    }

    public function estRetourPhysique(): bool
    {
        return in_array(
            $this->etatReception,
            ['Bon état', 'Abîmé réparable'],
            true
        );
    }

    public function estRegularisation(): bool
    {
        return in_array(
            $this->etatReception,
            ['Vendu', 'Détruit', 'Perdu'],
            true
        );
    }
    public function getRetour(): ?StockRetour
    {
        return $this->retour;
    }

    public function setRetour(StockRetour $retour): static
    {
        $this->retour = $retour;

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
}
