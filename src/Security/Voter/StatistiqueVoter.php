<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Enum\ZoneStatistique;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur les tableaux de bord : le rôle de la zone suffit.
 * ACCES ouvre la page d'ensemble dès qu'au moins une zone est accordée.
 *
 * @extends Voter<string, mixed>
 */
class StatistiqueVoter extends Voter
{
    public const string ACCES = 'STATISTIQUE_ACCES';

    public function __construct(
        private readonly Security $security,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ACCES === $attribute || null !== ZoneStatistique::tryFrom($attribute);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $zone = ZoneStatistique::tryFrom($attribute);
        $zones = null === $zone ? ZoneStatistique::cases() : [$zone];

        foreach ($zones as $candidate) {
            foreach ($candidate->roles() as $role) {
                if ($this->security->isGranted($role->value)) {
                    return true;
                }
            }
        }

        return false;
    }
}
