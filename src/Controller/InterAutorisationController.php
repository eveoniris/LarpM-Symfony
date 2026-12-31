<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\Role;
use App\Repository\UserRepository;
use App\Security\MultiRolesExpression;
use App\Service\CreationInterJeuService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Autorisations à usage unique de créer un personnage en inter-jeu. */
#[IsGranted(new MultiRolesExpression(Role::INTER_JEU, Role::ADMIN, Role::SCENARISTE))]
#[Route('/inter-jeu/autorisations', name: 'inter.autorisation.')]
class InterAutorisationController extends AbstractController
{
    #[Route('', name: 'list', methods: ['GET'], priority: 1)]
    public function listAction(UserRepository $userRepository): Response
    {
        return $this->render('inter/autorisations.html.twig', [
            'joueurs' => $userRepository->findAvecAutorisationInterJeu(),
        ]);
    }

    #[Route('/accorder', name: 'accorder', methods: ['POST'], priority: 1)]
    public function accorderAction(
        Request $request,
        UserRepository $userRepository,
        CreationInterJeuService $creationInterJeu,
    ): Response {
        $saisie = trim((string) $request->request->get('joueur'));
        $joueur = match (true) {
            '' === $saisie => null,
            ctype_digit($saisie) => $userRepository->find((int) $saisie),
            default => $userRepository->findOneBy(['email' => $saisie]),
        };

        if (!$this->isCsrfTokenValid('autorisation_interjeu_accorder', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide, recommencez.');
        } elseif (!$joueur instanceof User) {
            $this->addFlash('error', 'Aucun compte ne correspond à ce numéro ou à cet e-mail.');
        } elseif (null !== ($refus = $creationInterJeu->accorder($joueur, $this->getUserOrDeny()))) {
            $this->addFlash('error', $refus);
        } else {
            $this->addFlash('success', 'Autorisation accordée à ' . $joueur->getDisplayName() . '.');
        }

        return $this->retour($request, $joueur);
    }

    #[Route('/{user}/retirer', name: 'retirer', requirements: ['user' => '\d+'], methods: ['POST'], priority: 1)]
    public function retirerAction(
        #[MapEntity]
        User $user,
        Request $request,
        CreationInterJeuService $creationInterJeu,
    ): Response {
        if (!$this->isCsrfTokenValid('autorisation_interjeu_retirer_' . $user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide, recommencez.');
        } elseif ($creationInterJeu->retirer($user, $this->getUserOrDeny())) {
            $this->addFlash('success', 'Autorisation retirée.');
        } else {
            $this->addFlash('error', 'Ce joueur n\'a plus d\'autorisation à retirer.');
        }

        return $this->retour($request, $user);
    }

    private function retour(Request $request, ?User $joueur): Response
    {
        if ('fiche' === $request->request->get('retour') && $joueur instanceof User) {
            return $this->redirectToRoute('user.detail', ['user' => $joueur->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('inter.autorisation.list', [], Response::HTTP_SEE_OTHER);
    }
}
