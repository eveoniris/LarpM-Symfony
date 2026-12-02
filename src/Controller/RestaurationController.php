<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Restauration;
use App\Entity\User;
use App\Enum\Role;
use App\Form\RestaurationDeleteType;
use App\Form\RestaurationType;
use App\Repository\RestaurationRepository;
use App\Security\MultiRolesExpression;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class RestaurationController extends AbstractController
{
    /**
     * Ajouter une restauration.
     */
    #[Route('/restauration/add', name: 'restauration.add')]
    #[IsGranted('ROLE_ADMIN', message: 'You are not allowed to access to this page.')]
    public function addAction(Request $request, EntityManagerInterface $entityManager): RedirectResponse|Response
    {
        $form = $this->createForm(RestaurationType::class, new Restauration())->add('save', SubmitType::class, [
            'label' => 'Sauvegarder',
        ])->add('save_continue', SubmitType::class, ['label' => 'Sauvegarder & continuer']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $restauration = $form->getData();

            $entityManager->persist($restauration);
            $entityManager->flush();

            $this->addFlash('success', 'La restauration a été ajouté.');

            if ($form->get('save') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save')->isClicked()) {
                return $this->redirectToRoute('restauration.list', [], 303);
            }
            if ($form->get('save_continue') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save_continue')->isClicked()) {
                return $this->redirectToRoute('restauration.add', [], 303);
            }
        }

        return $this->render('restauration/add.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Suppression d'un lieu de restauration.
     */
    #[Route('/restauration/{id}/delete', name: 'restauration.delete')]
    #[IsGranted('ROLE_ADMIN', message: 'You are not allowed to access to this page.')]
    public function deleteAction(
        Request $request,
        #[MapEntity]
        Restauration $restauration,
        EntityManagerInterface $entityManager,
    ): RedirectResponse|Response {
        $form = $this->createForm(RestaurationDeleteType::class, $restauration)->add('save', SubmitType::class, [
            'label' => 'Supprimer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $restauration = $form->getData();

            $entityManager->remove($restauration);
            $entityManager->flush();

            $this->addFlash('success', 'Le lieu de restauration a été supprimé.');

            return $this->redirectToRoute('restauration.list', [], 303);
        }

        return $this->render('restauration/delete.twig', [
            'restauration' => $restauration,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Détail d'un lieu de restauration.
     */
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::GESTION))]
    #[Route('/restauration/detail/{id}', name: 'restauration.detail')]
    public function detailAction(Request $request, #[MapEntity] Restauration $restauration): Response
    {
        return $this->render('restauration/detail.twig', ['restauration' => $restauration]);
    }

    /**
     * Télécharger la liste des restaurations alimentaires.
     */
    #[Route('/restauration/download', name: 'restauration.download')]
    #[IsGranted('ROLE_ADMIN', message: 'You are not allowed to access to this page.')]
    public function downloadAction(RestaurationRepository $repository): StreamedResponse
    {
        return $this->csvIso('eveoniris_restaurations', ['nom', 'nombre'], static function () use ($repository): iterable {
            foreach ($repository->findAllOrderedByLabel() as $restauration) {
                yield [$restauration->getLabel(), $restauration->getParticipantHasRestaurations()->count()];
            }
        });
    }

    /**
     * Liste des restaurations.
     */
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::GESTION))]
    #[Route('/restauration/list', name: 'restauration.list')]
    public function listAction(Request $request, RestaurationRepository $repository): Response
    {
        $alias = 'r';

        $orderBy = $this->getRequestOrder(defOrderBy: 'label', alias: $alias, allowedFields: $repository->getFieldNames());

        $paginator = $repository->getPaginator(limit: $this->getRequestLimit(25), page: $this->getRequestPage(), orderBy: $orderBy, alias: $alias);

        return $this->render('restauration/list.twig', ['paginator' => $paginator]);
    }

    /**
     * Imprimer la liste des restaurations.
     */
    #[Route('/restauration/print', name: 'restauration.print')]
    #[IsGranted('ROLE_ADMIN', message: 'You are not allowed to access to this page.')]
    public function printAction(Request $request, RestaurationRepository $repository): Response
    {
        $restaurations = $repository->findAllOrderedByLabel();

        return $this->render('restauration/print.twig', ['restaurations' => $restaurations]);
    }

    /**
     * Liste des restrictions alimentaires.
     */
    #[Route('/restauration/{id}/restrictions', name: 'restauration.restrictions')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA))]
    public function restrictionsAction(
        Request $request,
        #[MapEntity]
        Restauration $restauration,
        RestaurationRepository $repository,
    ): Response {
        return $this->render('restauration/restrictions.twig', [
            'restauration' => $restauration,
            'restrictions' => $repository->gerRestrictionByGn($restauration),
        ]);
    }

    /**
     * Mise à jour d'un lieu de restauration.
     */
    #[Route('/restauration/{id}/update', name: 'restauration.update')]
    #[IsGranted('ROLE_ADMIN', message: 'You are not allowed to access to this page.')]
    public function updateAction(
        Request $request,
        #[MapEntity]
        Restauration $restauration,
        EntityManagerInterface $entityManager,
    ): Response {
        $form = $this->createForm(RestaurationType::class, $restauration)->add('save', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $restauration = $form->getData();
            $entityManager->persist($restauration);
            $entityManager->flush();

            $this->addFlash('success', 'La restauration alimentaire a été modifié.');

            return $this->redirectToRoute('restauration.list', [], 303);
        }

        return $this->render('restauration/update.twig', [
            'restauration' => $restauration,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Liste des utilisateurs ayant ce lieu de restauration.
     * TODO: optimize query by pagination.
     */
    #[Route('/restauration/{id}/users', name: 'restauration.users')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA))]
    public function usersAction(
        Request $request,
        #[MapEntity]
        Restauration $restauration,
        RestaurationRepository $repository,
    ): Response {
        return $this->render('restauration/users.twig', [
            'restauration' => $restauration,
            'restaurations' => $repository->getUsersByGn($restauration),
        ]);
    }

    /**
     * Liste des utilisateurs ayant ce lieu de restauration.
     * TODO optimize.
     */
    #[Route('/restauration/{id}/users-export', name: 'restauration.users.export')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA))]
    public function usersExportAction(#[MapEntity] Restauration $restauration): StreamedResponse
    {
        $entete = ['nom', 'prenom', 'restriction'];

        return $this->csvIso('eveoniris_restaurations_' . (string) $restauration->getId(), $entete, static function () use ($restauration): iterable {
            foreach ($restauration->getUserByGn() as $usersDuGn) {
                /** @var list<User|null> $users */
                $users = $usersDuGn['users'];
                foreach ($users as $user) {
                    $restrictions = [];
                    foreach ($user?->getRestrictions() ?? [] as $restriction) {
                        $restrictions[] = $restriction->getLabel();
                    }

                    yield [
                        $user?->getEtatCivil()?->getNom(),
                        $user?->getEtatCivil()?->getPrenom(),
                        implode(' - ', $restrictions),
                    ];
                }
            }
        });
    }
}
