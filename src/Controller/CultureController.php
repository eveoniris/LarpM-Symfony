<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Culture;
use App\Enum\Role;
use App\Form\Culture\CultureDeleteType;
use App\Form\Culture\CultureType;
use App\Security\MultiRolesExpression;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(new MultiRolesExpression(Role::ORGA, Role::COHERENCE, Role::CARTOGRAPHE, Role::SCENARISTE))]
class CultureController extends AbstractController
{
    /**
     * Liste des culture.
     */
    #[Route('/culture', name: 'culture.index')]
    public function indexAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        $cultures = $entityManager->getRepository(Culture::class)->findAll();

        return $this->render('culture\index.twig', [
            'cultures' => $cultures,
        ]);
    }

    /**
     * Ajout d'une culture.
     */
    #[Route('/culture/add', name: 'culture.add')]
    #[IsGranted(new MultiRolesExpression(Role::COHERENCE))]
    public function addAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(CultureType::class, new Culture());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $culture = $form->getData();
            $entityManager->persist($culture);
            $entityManager->flush();

            $this->addFlash('success', 'La culture a été ajoutée.');

            return $this->redirectToRoute('culture.index', [], 303);
        }

        return $this->render('culture\add.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Détail d'une culture.
     */
    #[Route('/culture/{culture}/detail', name: 'culture.detail')]
    public function detailAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Culture $culture,
    ): Response {
        return $this->render('culture\detail.twig', [
            'culture' => $culture,
        ]);
    }

    /**
     * Mise à jour d'une culture.
     */
    #[Route('/culture/{culture}/update', name: 'culture.update')]
    #[IsGranted(new MultiRolesExpression(Role::COHERENCE))]
    public function updateAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Culture $culture,
    ): Response {
        $form = $this->createForm(CultureType::class, $culture);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $culture = $form->getData();
            $entityManager->persist($culture);
            $entityManager->flush();

            $this->addFlash('success', 'La culture a été mise à jour.');

            return $this->redirectToRoute('culture.index', [], 303);
        }

        return $this->render('culture\update.twig', [
            'form' => $form->createView(),
            'culture' => $culture,
        ]);
    }

    /**
     * Suppression d'une culture.
     */
    #[Route('/culture/{culture}/delete', name: 'culture.delete')]
    #[IsGranted(new MultiRolesExpression(Role::COHERENCE))]
    public function deleteAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Culture $culture,
    ): Response {
        $form = $this->createForm(CultureDeleteType::class, $culture)->add('submit', \Symfony\Component\Form\Extension\Core\Type\SubmitType::class, ['label' => 'Supprimer']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $culture = $form->getData();
            $entityManager->remove($culture);
            $entityManager->flush();

            $this->addFlash('success', 'La culture a été supprimée.');

            return $this->redirectToRoute('culture.index', [], 303);
        }

        return $this->render('culture\delete.twig', [
            'form' => $form->createView(),
            'culture' => $culture,
        ]);
    }
}
