<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\User;
use App\Enum\Role;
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
        $isAdmin = false;
        foreach ($roles as $role) {
            if (!$this->isGranted($role->value)) {
                continue;
            }

            $isAdmin = true;
        }

        $isPersonnage = false;
        foreach ($this->getUser()?->getPersonnages() ?? [] as $personnageUser) {
            if ($personnageUser->getId() !== $personnage->getId()) {
                continue;
            }

            $isPersonnage = true;
        }

        $this->setCan(self::IS_ADMIN, $isAdmin);
        $this->setCan(self::IS_MEMBRE, $isPersonnage);
        $this->setCan(self::CAN_MANAGE, $isAdmin);
        $this->setCan(self::CAN_READ_PRIVATE, $isPersonnage || $isAdmin);
        $this->setCan(self::CAN_READ_SECRET, $isPersonnage || $isAdmin);
        $this->setCan(self::CAN_WRITE, $isPersonnage || $isAdmin);
        $this->setCan(self::CAN_READ, $isPersonnage || $this->can(self::CAN_READ));

        /** @var User $user */
        $user = $this->getUser();
        // Doit être connecté
        if (!$this->isGranted(Role::USER->value)) {
            throw new AccessDeniedException();
        }

        // Est l'interprète du personnage
        if ($personnage->getUser()?->getId() === $user->getId()) {
            return;
        }

        // Est un niveau admin suffisant
        if ($roles) {
            /** @var Role $role */
            foreach ($roles as $role) {
                if ($this->isGranted($role->value)) {
                    return;
                }
            }
        }

        throw new AccessDeniedException();
    }

    protected function getParticipant(Personnage $personnage, Request $request): ?Participant
    {
        if ($id = $request->query->get('participant')) {
            $participant = $this->entityManager->getRepository(Participant::class)->findOneBy(['id' => $id]);
            if ($participant) {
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
