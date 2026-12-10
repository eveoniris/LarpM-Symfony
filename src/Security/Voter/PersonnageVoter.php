<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Personnage;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class PersonnageVoter extends Voter
{
    public const PERSONNAGE_CREATE = 'PERSONNAGE_CREATE';

    /** L'utilisateur connecté est le joueur (interprète) du personnage. Ne dit rien des rôles staff. */
    public const JOUEUR = 'PERSONNAGE_JOUEUR';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::PERSONNAGE_CREATE === $attribute || self::JOUEUR === $attribute && $subject instanceof Personnage;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?\Symfony\Component\Security\Core\Authorization\Voter\Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        if (self::JOUEUR === $attribute) {
            return $subject instanceof Personnage && null !== $user->getId() && $subject->getUser()?->getId() === $user->getId();
        }

        if (self::PERSONNAGE_CREATE !== $attribute) {
            return false;
        }

        if (!$user->isEtatCivilComplet()) {
            return false;
        }

        return true;
    }
}
