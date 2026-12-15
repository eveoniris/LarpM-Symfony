<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DemandeDonneesScenariste;
use App\Entity\User;
use App\Repository\DemandeDonneesScenaristeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Nettoyage demandé aux scénaristes après un effacement de données personnelles : liste de leurs demandes et case « fait ».
 *
 * Chaque scénariste ne voit et ne coche que ses propres lignes.
 */
#[IsGranted('ROLE_SCENARISTE')]
final class ScenaristeNettoyageController extends AbstractController
{
    public const string CSRF_ID = 'scenariste_nettoyage';

    #[Route('/scenariste/nettoyage-donnees', name: 'scenariste.nettoyage', methods: ['GET'])]
    public function indexAction(DemandeDonneesScenaristeRepository $repository): Response
    {
        $user = $this->getUser();
        $lignes = $user instanceof User ? $repository->findPourScenariste($user) : [];

        return $this->render('scenariste/nettoyage.twig', [
            'attente' => array_values(array_filter($lignes, static fn (DemandeDonneesScenariste $l): bool => !$l->estFait())),
            'faites' => array_values(array_filter($lignes, static fn (DemandeDonneesScenariste $l): bool => $l->estFait())),
        ]);
    }

    #[Route('/scenariste/nettoyage-donnees/{suivi}/fait', name: 'scenariste.nettoyage.fait', requirements: ['suivi' => Requirement::DIGITS], methods: ['POST'])]
    public function faitAction(#[MapEntity(id: 'suivi')] DemandeDonneesScenariste $suivi, Request $request, EntityManagerInterface $entityManager): RedirectResponse
    {
        if (!$this->isCsrfTokenValid(self::CSRF_ID, $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Jeton CSRF invalide.');
        }

        $user = $this->getUser();
        if (!$user instanceof User || $suivi->getScenariste()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('Ce nettoyage ne vous est pas attribué.');
        }

        $suivi->marquerFait();
        $entityManager->flush();
        $this->addFlash('success', sprintf('Nettoyage de la demande %s marqué comme fait.', $suivi->getDemande()->getReference()));

        return $this->redirectToRoute('scenariste.nettoyage');
    }
}
