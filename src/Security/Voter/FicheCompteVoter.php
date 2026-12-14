<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\User;
use App\Enum\Role;
use App\Repository\UserRepository;
use SensitiveParameter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Qui peut ouvrir la fiche d'un compte (/user/{id}).
 *
 * @extends Voter<string, User>
 */
class FicheCompteVoter extends Voter implements ResetInterface
{
    /** Ouvrir la fiche, quelle que soit la vue. */
    public const string VOIR = 'FICHE_COMPTE';

    /** Vue habituelle. Sans elle, VOIR ne donne que les moyens de contact. */
    public const string COMPLETE = 'FICHE_COMPTE_COMPLETE';

    /** @var array<int, list<int>> */
    private array $scenaristes = [];

    public function __construct(
        private readonly Security $security,
        private readonly UserRepository $userRepository,
    ) {
    }

    public function reset(): void
    {
        $this->scenaristes = [];
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VOIR, self::COMPLETE], strict: true) && $subject instanceof User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, #[SensitiveParameter] TokenInterface $token, ?Vote $vote = null): bool
    {
        $lecteur = $token->getUser();
        if (!$lecteur instanceof User) {
            return false;
        }

        /** @var User $subject */
        if (
            $subject->getId() === $lecteur->getId()
            || $this->security->isGranted(Role::ORGA->value)
            || $this->security->isGranted(Role::SCENARISTE->value)
            || $this->security->isGranted(Role::GESTION->value)
        ) {
            return true;
        }

        if (self::COMPLETE === $attribute) {
            return false;
        }

        // Une seule lecture par lecteur, les listes posant la question pour chaque ligne.
        $idLecteur = (int) $lecteur->getId();
        $this->scenaristes[$idLecteur] ??= $this->userRepository->idsScenaristesDe($lecteur);

        return \in_array($subject->getId(), $this->scenaristes[$idLecteur], strict: true);
    }
}
