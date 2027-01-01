<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Qui a créé ou modifié la fiche d'un objet du stock, et quand. Les transferts ont leur propre trace (StockMouvement).
 */
#[ORM\Entity]
class StockHistorique
{
    public const string CREATION = 'Création';
    public const string MODIFICATION = 'Modification';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $date;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private StockObjet $objet,
        #[ORM\Column(length: 20)]
        private string $action,
        /** Vide si le compte a été supprimé depuis, ou si l'action vient d'une commande. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        private ?User $utilisateur,
    ) {
        $this->date = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getObjet(): StockObjet
    {
        return $this->objet;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getUtilisateur(): ?User
    {
        return $this->utilisateur;
    }
}
