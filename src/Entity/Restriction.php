<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\RestrictionRepository;
use DateTime;
use Doctrine\ORM\Mapping\Entity;
use Stringable;

#[Entity(repositoryClass: RestrictionRepository::class)]
class Restriction extends BaseRestriction implements Stringable
{
    /** Aucune restriction : exclusive, compte comme une saisie. */
    public const string CODE_AUCUNE = 'AUCUNE';

    /** Autre restriction : la nature est à préciser par mail à la gestion. */
    public const string CODE_AUTRE = 'AUTRE';

    public const string MAIL_GESTION = 'gestion@eveoniris.com';

    public function __construct()
    {
        parent::__construct();
        $this->setCreationDate(new DateTime('NOW'));
        $this->setUpdateDate(new DateTime('NOW'));
    }

    public function __toString(): string
    {
        return $this->getLabel();
    }

    public function isAucune(): bool
    {
        return self::CODE_AUCUNE === $this->getCode();
    }

    public function isAutre(): bool
    {
        return self::CODE_AUTRE === $this->getCode();
    }

    /** « Aucune » et « Autre » sont toujours proposées : ni retirées, ni fusionnées, ni supprimées. */
    public function isProtegee(): bool
    {
        return \in_array($this->getCode(), [self::CODE_AUCUNE, self::CODE_AUTRE], strict: true);
    }

    /**
     * Fourni le créateur de la restriction.
     */
    public function getAuteur(): User
    {
        return $this->getUserRelatedByAuteurId();
    }

    /**
     * Défini le créateur de la restriction.
     */
    public function setAuteur(User $User): static
    {
        $this->setUserRelatedByAuteurId($User);

        return $this;
    }
}
