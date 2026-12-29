<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\GroupeGn;
use App\Entity\User;
use App\Enum\Role;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur les navires d'un groupe pendant une session de jeu.
 *
 * - VOIR : la liste des navires et leur position. Le joueur qui décide pour les navires (voir GroupeGn::getDecideurNavires), et
 *   l'équipe de jeu.
 * - NOMMER : donner un alias. Le même joueur, et lui seul, sur la dernière session du groupe : l'alias suit le navire d'opus en
 *   opus, un ancien navigateur ne le change plus.
 *
 * @extends Voter<string, GroupeGn>
 */
class NavireVoter extends Voter
{
    public const string VOIR = 'NAVIRE_VOIR';

    public const string NOMMER = 'NAVIRE_NOMMER';

    public function __construct(
        private readonly Security $security,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VOIR, self::NOMMER], strict: true) && $subject instanceof GroupeGn;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();
        if (!$utilisateur instanceof User) {
            return false;
        }

        $decide = null !== $utilisateur->getId() && $subject->getDecideurNavires()?->getId() === $utilisateur->getId();

        return match ($attribute) {
            self::VOIR => $decide || $this->security->isGranted(Role::WARGAME->value),
            self::NOMMER => $decide && $subject->getGroupe()->getNextSession() === $subject,
            default => false,
        };
    }
}
