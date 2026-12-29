<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\SecondaryGroup;
use App\Entity\SecondaryGroupBackground;
use App\Enum\Role;
use App\Enum\VisibilityType;
use App\Form\GroupeSecondaire\GroupeSecondaireBackgroundType;
use App\Form\GroupeSecondaire\GroupeSecondaireDocumentType;
use DateTime;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Saisie, par la scénarisation, des backgrounds et des documents d'un groupe secondaire.
 */
#[IsGranted(Role::SCENARISTE->value)]
class GroupeSecondaireContenuController extends AbstractController
{
    #[Route('/groupeSecondaire/{groupeSecondaire}/background/add', name: 'groupeSecondaire.background.add', requirements: ['groupeSecondaire' => Requirement::DIGITS])]
    public function backgroundAddAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
    ): RedirectResponse|Response {
        $background = new SecondaryGroupBackground();
        $background->setSecondaryGroup($groupeSecondaire);
        $background->setVisibility(VisibilityType::PRIVATE);

        return $this->handleBackgroundForm($request, $groupeSecondaire, $background, 'Ajouter un background');
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/background/{background}/update', name: 'groupeSecondaire.background.update', requirements: [
        'groupeSecondaire' => Requirement::DIGITS,
        'background' => Requirement::DIGITS,
    ])]
    public function backgroundUpdateAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        #[MapEntity]
        SecondaryGroupBackground $background,
    ): RedirectResponse|Response {
        $this->checkBelongsToGroup($background, $groupeSecondaire);

        return $this->handleBackgroundForm($request, $groupeSecondaire, $background, 'Modifier un background');
    }

    // GET et POST seulement : genericDelete supprime sans jeton sur une requête DELETE.
    #[Route(
        '/groupeSecondaire/{groupeSecondaire}/background/{background}/delete',
        name: 'groupeSecondaire.background.delete',
        requirements: ['groupeSecondaire' => Requirement::DIGITS, 'background' => Requirement::DIGITS],
        methods: ['GET', 'POST'],
    )]
    public function backgroundDeleteAction(
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        #[MapEntity]
        SecondaryGroupBackground $background,
    ): RedirectResponse|Response {
        $this->checkBelongsToGroup($background, $groupeSecondaire);

        return $this->genericDelete(
            $background,
            'Supprimer un background',
            'Le background a été supprimé.',
            ['route' => 'groupeSecondaire.detail.tab', 'params' => ['groupeSecondaire' => $groupeSecondaire->getId(), 'tab' => 'backgrounds']],
            [...$this->breadcrumbGroupe($groupeSecondaire, 'backgrounds'), ['name' => 'Supprimer un background']],
        );
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/documents', name: 'groupeSecondaire.documents', requirements: ['groupeSecondaire' => Requirement::DIGITS])]
    public function documentsAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
    ): RedirectResponse|Response {
        $form = $this->createForm(GroupeSecondaireDocumentType::class, $groupeSecondaire)
            ->add('submit', SubmitType::class, ['label' => 'Enregistrer']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'Les documents du groupe ont été enregistrés.');

            return $this->redirectToTab($groupeSecondaire, 'documents');
        }

        return $this->render('groupeSecondaire/contenu.twig', [
            'title' => 'Documents du groupe',
            'breadcrumb' => [...$this->breadcrumbGroupe($groupeSecondaire, 'documents'), ['name' => 'Modifier la liste']],
            'form' => $form->createView(),
        ]);
    }

    private function handleBackgroundForm(
        Request $request,
        SecondaryGroup $groupeSecondaire,
        SecondaryGroupBackground $background,
        string $title,
    ): RedirectResponse|Response {
        $form = $this->createForm(GroupeSecondaireBackgroundType::class, $background)
            ->add('submit', SubmitType::class, ['label' => 'Enregistrer']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // L'auteur reste celui de la création.
            if (null === $background->getUser()) {
                $background->setUser($this->getUser());
            }

            $background->setUpdateDate(new DateTime('NOW'));
            $this->entityManager->persist($background);
            $this->entityManager->flush();
            $this->addFlash('success', 'Le background a été enregistré.');

            return $this->redirectToTab($groupeSecondaire, 'backgrounds');
        }

        return $this->render('groupeSecondaire/contenu.twig', [
            'title' => $title,
            'breadcrumb' => [...$this->breadcrumbGroupe($groupeSecondaire, 'backgrounds'), ['name' => $title]],
            'form' => $form->createView(),
        ]);
    }

    private function checkBelongsToGroup(SecondaryGroupBackground $background, SecondaryGroup $groupeSecondaire): void
    {
        if ($background->getSecondaryGroup()?->getId() !== $groupeSecondaire->getId()) {
            throw $this->createNotFoundException('Ce background n\'appartient pas à ce groupe.');
        }
    }

    private function redirectToTab(SecondaryGroup $groupeSecondaire, string $tab): RedirectResponse
    {
        return $this->redirectToRoute('groupeSecondaire.detail.tab', ['groupeSecondaire' => $groupeSecondaire->getId(), 'tab' => $tab], 303);
    }

    /**
     * @return list<array{route?: string, name: string}>
     */
    private function breadcrumbGroupe(SecondaryGroup $groupeSecondaire, string $tab): array
    {
        return [
            ['route' => $this->generateUrl('groupeSecondaire.list'), 'name' => 'Liste des groupes secondaires'],
            [
                'route' => $this->generateUrl('groupeSecondaire.detail.tab', ['groupeSecondaire' => $groupeSecondaire->getId(), 'tab' => $tab]),
                'name' => (string) $groupeSecondaire->getLabel(),
            ],
        ];
    }
}
