<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GroupeGnRepository;
use App\Trait\GroupeGnResponsableTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping\Entity;

// @mago-expect lint:cyclomatic-complexity
#[Entity(repositoryClass: GroupeGnRepository::class)]
class GroupeGn extends BaseGroupeGn
{
    use GroupeGnResponsableTrait;

    public function __construct()
    {
        parent::__construct();
        $this->agents ??= 0;
        $this->sieges ??= 0;
        $this->initiative ??= 0;
        $this->bateaux ??= 0;
    }

    /**
     * Nombre de places de la session : la limite manuelle si elle existe, sinon le calcul automatique (voir Groupe::getPlaceTotal).
     */
    public function getPlaceTotal(): int
    {
        return $this->getGroupe()->getPlaceTotal($this->getGn());
    }

    /**
     * Participants qui comptent dans les places du groupe (les aides de camp sont exclus).
     *
     * @return Collection<int, Participant>
     */
    public function getParticipantsComptes(): Collection
    {
        return $this->getParticipants()->filter(static fn (Participant $participant): bool => $participant->getBillet()?->isCompteDansPlaces() ?? true);
    }

    public function getNombreMembres(): int
    {
        return $this->getParticipantsComptes()->count();
    }

    public function getNombreAidesDeCamp(): int
    {
        return $this->getParticipants()->count() - $this->getNombreMembres();
    }

    /**
     * Nombre de membres que le groupe aurait si ce participant le rejoignait, quand cela dépasse la limite
     * de places ; null sinon (aussi pour une aide de camp ou un participant déjà membre).
     */
    public function getMembresSiDepassement(Participant $participant): ?int
    {
        if ($this->getParticipants()->contains($participant) || !($participant->getBillet()?->isCompteDansPlaces() ?? true)) {
            return null;
        }

        $apres = $this->getNombreMembres() + 1;

        return $apres > $this->getPlaceTotal() ? $apres : null;
    }

    /**
     * Places libres (négatif si le groupe dépasse sa limite).
     */
    public function getPlaceLibre(): int
    {
        return $this->getPlaceTotal() - $this->getNombreMembres();
    }

    public function addAgent(): static
    {
        ++$this->agents;

        return $this;
    }

    public function addBateau(): static
    {
        ++$this->bateaux;

        return $this;
    }

    /**
     * Fourni la liste des personnages de cette session de jeu.
     */
    /** @return Collection<int, Personnage> */
    public function getPersonnages(): Collection
    {
        $personnages = new ArrayCollection();

        foreach ($this->getParticipants() as $participant) {
            if (!$participant->getPersonnage()) {
                continue;
            }

            $personnages->add($participant->getPersonnage());
        }

        return $personnages;
    }

    /**
     * Fourni le responsable de cette session de jeu.
     */
    public function getResponsable(): ?Participant
    {
        return $this->getParticipant();
    }

    public function isCamarilla(Personnage|Participant $personnage): bool
    {
        if ($personnage instanceof Participant) {
            $personnage = $personnage->getPersonnage();
        }

        return $this->getCamarilla(false)?->getId() === $personnage->getId();
    }

    public function isConnetable(Personnage|Participant $personnage): bool
    {
        if ($personnage instanceof Participant) {
            $personnage = $personnage->getPersonnage();
        }

        return $this->getConnetable(false)?->getId() === $personnage->getId();
    }

    public function isIntendant(Personnage|Participant $personnage): bool
    {
        if ($personnage instanceof Participant) {
            $personnage = $personnage->getPersonnage();
        }

        return $this->getIntendant(false)?->getId() === $personnage->getId();
    }

    public function isNavigateur(Personnage|Participant $personnage): bool
    {
        if ($personnage instanceof Participant) {
            $personnage = $personnage->getPersonnage();
        }

        return $this->getNavigateur(false)?->getId() === $personnage->getId();
    }

    /**
     * Joueur qui décide pour les navires du groupe : le navigateur, à défaut le suzerain, à défaut le responsable
     * administratif de la session puis du groupe.
     */
    public function getDecideurNavires(): ?User
    {
        return $this->getNavigateur()?->getUser() ?? $this->getSuzerain()?->getUser() ?? $this->getParticipant()?->getUser() ?? $this->getGroupe()->getUserRelatedByResponsableId();
    }

    /**
     * Les six titres de la session, par clé du retour de groupe (strict : un titre vide n'est pas remplacé par celui du suzerain).
     *
     * @return array<string, Personnage|null>
     */
    public function titulaires(): array
    {
        return [
            'suzerain' => $this->getSuzerin(),
            'chef_guerre' => $this->getConnetable(),
            'diplomate' => $this->getDiplomate(),
            'intendant' => $this->getIntendant(),
            'navigateur' => $this->getNavigateur(),
            'eminence_grise' => $this->getCamarilla(),
        ];
    }

    /**
     * Le chef de groupe (participant responsable) et les joueurs des personnages titrés peuvent remplir le retour de groupe.
     */
    public function peutSaisirRetour(User $utilisateur): bool
    {
        if (null !== $utilisateur->getId() && $this->getParticipant()?->getUser()?->getId() === $utilisateur->getId()) {
            return true;
        }

        foreach ($this->titulaires() as $personnage) {
            if (null !== $personnage && null !== $utilisateur->getId() && $personnage->getUser()?->getId() === $utilisateur->getId()) {
                return true;
            }
        }

        return false;
    }

    public function isResponsable(Personnage|Participant $personnage): bool
    {
        if ($personnage instanceof Participant) {
            return $this->getParticipant()?->getId() === $personnage->getId();
        }

        return $this->getParticipant()?->getPersonnage()?->getId() === $personnage->getId();
    }

    public function isSuzerain(Personnage|Participant|null $personnage): bool
    {
        if (null === $personnage) {
            return false;
        }

        if ($personnage instanceof Participant) {
            $personnage = $personnage->getPersonnage();
        }

        $suzerain = $this->getSuzerain(false);

        if (null === $suzerain) {
            return false;
        }

        return $suzerain->getId() === $personnage?->getId();
    }

    /**
     * Défini le responsable de cette session de jeu.
     */
    public function setResponsable(?Participant $participant = null): static
    {
        $this->setParticipant($participant);
        // Le droit de responsable est aussi porté par le groupe : il suit le nouveau responsable.
        $this->synchroniserResponsableGroupe($participant);

        return $this;
    }

    /**
     * Supprime le responsable de cette session de jeu.
     */
    public function setResponsableNull(): static
    {
        return $this->setResponsable();
    }
}
