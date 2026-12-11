<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Participant;
use App\Entity\Personnage;
use App\Enum\Role;
use App\Security\Voter\PersonnageVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Aides communes aux contrôleurs des pages d'un personnage : droits d'accès à la fiche, participation concernée
 * et verrou du groupe.
 */
abstract class AbstractPersonnageController extends AbstractController
{
    /** @param array<int, Role> $roles */
    protected function hasAccess(Personnage $personnage, array $roles = [Role::ORGA, Role::ADMIN]): void
    {
        $isAdmin = $this->hasRoles($roles);
        $isPersonnage = $this->isGranted(PersonnageVoter::JOUEUR, $personnage);

        $this->setCan(self::IS_ADMIN, $isAdmin);
        $this->setCan(self::IS_MEMBRE, $isPersonnage);
        $this->setCan(self::CAN_MANAGE, $isAdmin);
        $this->setCan(self::CAN_READ_PRIVATE, $isPersonnage || $isAdmin);
        $this->setCan(self::CAN_READ_SECRET, $isPersonnage || $isAdmin);
        $this->setCan(self::CAN_WRITE, $isPersonnage || $isAdmin);
        $this->setCan(self::CAN_READ, $isPersonnage || $this->can(self::CAN_READ));

        // Doit être connecté, puis être l'interprète du personnage ou avoir un des rôles demandés
        if (!$this->isGranted(Role::USER->value) || !$isPersonnage && !$isAdmin) {
            throw new AccessDeniedException();
        }
    }

    protected function getParticipant(Personnage $personnage, Request $request): ?Participant
    {
        if ($id = $request->query->get('participant')) {
            // Le participant désigné dans l'URL doit être une participation de ce personnage
            $participant = $this->entityManager->getRepository(Participant::class)->findOneBy(['id' => $id]);
            if ($participant && $participant->getPersonnage()?->getId() === $personnage->getId()) {
                return $participant;
            }
        }

        return $personnage->getLastParticipant();
    }

    /**
     * @param array<string, mixed>|null $routeParams
     */
    protected function checkPersonnageGroupeLock(
        Personnage $personnage,
        ?Participant $participant = null,
        ?string $route = null,
        ?array $routeParams = null,
        ?string $msg = null,
    ): ?RedirectResponse {
        if (!$participant) {
            $participant = $personnage->getLastParticipant();
        }

        return $this->checkGroupeLocked(
            $personnage->getLastParticipantGnGroupe(),
            $route ?? 'personnage.detail',
            $routeParams ?? ['personnage' => $personnage->getId(), 'participant' => $participant?->getId()],
            $msg ?? "Désolé, il n'est plus possible de modifier ce personnage.",
        );
    }
}
