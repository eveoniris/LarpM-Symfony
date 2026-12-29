<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\VisibilityType;
use App\Repository\SecondaryGroupBackgroundRepository;
use DateTime;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SecondaryGroupBackgroundRepository::class)]
#[ORM\Table(name: 'secondary_group_background')]
class SecondaryGroupBackground extends BaseSecondaryGroupBackground
{
    public function __construct()
    {
        $this->setCreationDate(new DateTime('NOW'));
        $this->setUpdateDate(new DateTime('NOW'));
    }

    public function getLabel(): string
    {
        return $this->getTitre();
    }

    /**
     * Un background est-il lisible par quelqu'un qui a accès à la page du groupe ?
     */
    public function isVisibleFor(bool $isScenariste, bool $isMembre, bool $isResponsable, ?User $user): bool
    {
        if ($isScenariste) {
            return true;
        }

        return match ($this->getVisibility()) {
            VisibilityType::PUBLIC => true,
            VisibilityType::GROUPE_MEMBER => $isMembre || $isResponsable,
            VisibilityType::GROUPE_OWNER => $isResponsable,
            VisibilityType::AUTHOR => null !== $user && $user->getId() === $this->getUser()?->getId(),
            VisibilityType::PRIVATE => false,
        };
    }
}
