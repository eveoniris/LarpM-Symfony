<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Background;
use App\Entity\Gn;
use App\Entity\Groupe;
use App\Enum\Role;
use App\Enum\VisibilityType;
use App\Form\BackgroundDeleteType;
use App\Form\BackgroundFindType;
use App\Form\BackgroundType;
use App\Repository\BackgroundRepository;
use App\Repository\GnRepository;
use App\Repository\GroupeGnRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class BackgroundController extends AbstractController
{
    /**
     * Ajout d'un background.
     */
    #[Route('/background/groupe/{groupe}/add', name: 'background.add')]
    #[IsGranted('ROLE_SCENARISTE')]
    public function addAction(Request $request, #[MapEntity] Groupe $groupe): RedirectResponse|Response
    {
        $background = new Background();
        $background->setGroupe($groupe);

        $form = $this->createForm(BackgroundType::class, $background, ['groupeId' => $groupe->getId()])->add('visibility', EnumType::class, [
            'required' => true,
            'label' => 'Visibilité',
            'choice_label' => 'label',
            'class' => VisibilityType::class,
        ])->add('save', SubmitType::class, ['label' => 'Sauvegarder']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $background = $form->getData();
            $background->setUser($this->getUser());

            $this->entityManager->persist($background);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le background a été ajouté.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $background->getGroupe()->getId()], 303);
        }

        return $this->render('background/add.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Suppression d'un background.
     */
    #[Route('/background/{background}/delete', name: 'background.delete')]
    #[IsGranted('ROLE_SCENARISTE')]
    public function deleteAction(
        Request $request,
        EntityManagerInterface $entityManager,
        Background $background,
    ): Response {
        $form = $this->createForm(BackgroundDeleteType::class, $background)->add('save', SubmitType::class, [
            'label' => 'Supprimer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $background = $form->getData();
            $entityManager->remove($background);
            $entityManager->flush();

            $this->addFlash('success', 'Le background a été supprimé.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $background->getGroupe()->getId()], 303);
        }

        return $this->render('background/delete.twig', [
            'form' => $form->createView(),
            'background' => $background,
        ]);
    }

    /**
     * Détail d'un background.
     */
    #[Route('/background/{background}', name: 'background.detail', requirements: ['background' => '\d+'])]
    public function detailAction(#[MapEntity] Background $background): Response
    {
        if ($this->groupeService->isUserIsGroupeResponsable($background->getGroupe())) {
            $isMembre = true;
        } else {
            $isMembre = $this->groupeService->isUserIsGroupeMember($background->getGroupe());
        }

        if (!$isMembre && !$this->isGranted(Role::SCENARISTE->value)) {
            throw new AccessDeniedHttpException();
        }

        if (!$this->groupeService->isVisibleForCurrentUser($background)) {
            throw new AccessDeniedHttpException();
        }

        return $this->render('background/detail.twig', [
            'background' => $background,
        ]);
    }

    /**
     * Présentation des backgrounds.
     */
    #[Route('/background', name: 'background.list')]
    #[IsGranted('ROLE_SCENARISTE')]
    public function listAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        $order_by = $request->query->get('order_by') ?: 'id';
        $order_dir = 'DESC' == $request->query->get('order_dir') ? 'DESC' : 'ASC';
        $limit = (int) ($request->query->get('limit') ?: 50);
        $page = (int) ($request->query->get('page') ?: 1);
        $offset = ($page - 1) * $limit;
        $type = null;
        $value = null;

        $form = $this->createForm(BackgroundFindType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $type = $data['type'];
            $value = $data['value'];
        }

        $repo = $entityManager->getRepository(Background::class);
        $backgrounds = $repo->findList((string) $type, $value, ['by' => $order_by, 'dir' => $order_dir], $limit, $offset);

        $paginator = $repo->findPaginatedQuery($backgrounds, $this->getRequestLimit(), $this->getRequestPage());

        return $this->render('background/list.twig', [
            'paginator' => $paginator,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Impression de tous les backgrounds de personnage.
     */
    #[Route('/background/personnage/print', name: 'background.personnage.print')]
    #[IsGranted('ROLE_SCENARISTE')]
    public function personnagePrintAction(GnRepository $gnRepository, GroupeGnRepository $groupeGnRepository): RedirectResponse|Response
    {
        $gn = $this->gnActifUnique($gnRepository);
        if (!$gn instanceof Gn) {
            return $this->redirectToRoute('background.list');
        }

        $groupeGns = $groupeGnRepository->findByGn($gn->getId());

        return $this->render('background/personnagePrint.twig', [
            'groupeGns' => $groupeGns,
        ]);
    }

    /**
     * Impression de tous les backgrounds de groupe.
     */
    #[Route('/background/print', name: 'background.print')]
    #[IsGranted('ROLE_SCENARISTE')]
    public function printAction(GnRepository $gnRepository, BackgroundRepository $backgroundRepository): RedirectResponse|Response
    {
        $gn = $this->gnActifUnique($gnRepository);
        if (!$gn instanceof Gn) {
            return $this->redirectToRoute('background.list');
        }

        $backgrounds = $backgroundRepository->findBackgrounds($gn->getId());

        return $this->render('background/print.twig', [
            'backgrounds' => $backgrounds,
        ]);
    }

    /** Les impressions portent sur le seul GN actif : sans GN actif, ou avec plusieurs, on revient à la liste avec un message. */
    private function gnActifUnique(GnRepository $gnRepository): ?Gn
    {
        $gns = $gnRepository->findActive();
        if (1 === \count($gns)) {
            return $gns[0];
        }

        $this->addFlash(
            'error',
            0 === \count($gns)
                ? 'Aucun GN actif trouvé. Veuillez activer le GN en préparation.'
                : "Il ne peut pas y avoir plus d'un GN actif à la fois. Merci de désactiver le GN précédent.",
        );

        return null;
    }

    /**
     * Mise à jour d'un background.
     */
    #[Route('/background/{background}/update', name: 'background.update')]
    #[IsGranted('ROLE_SCENARISTE')]
    public function updateAction(
        Request $request,
        EntityManagerInterface $entityManager,
        Background $background,
    ): Response {
        $form = $this->createForm(BackgroundType::class, $background)->add('visibility', EnumType::class, [
            'required' => true,
            'label' => 'Visibilité',
            'choice_label' => 'label',
            'class' => VisibilityType::class,
        ])->add('save', SubmitType::class, ['label' => 'Sauvegarder']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $background = $form->getData();
            $background->setUpdateDate(new DateTime('NOW'));

            $entityManager->persist($background);
            $entityManager->flush();

            $this->addFlash('success', 'Le background a été ajouté.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $background->getGroupe()->getId()], 303);
        }

        return $this->render('background/update.twig', [
            'form' => $form->createView(),
            'background' => $background,
        ]);
    }
}
