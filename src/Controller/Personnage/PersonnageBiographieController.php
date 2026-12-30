<?php

declare(strict_types=1);

namespace App\Controller\Personnage;

use App\Controller\AbstractPersonnageController;
use App\Entity\Personnage;
use App\Entity\PersonnageBackground;
use App\Entity\PersonnageChronologie;
use App\Entity\PersonnageLignee;
use App\Enum\Role;
use App\Form\Personnage\PersonnageChronologieType;
use App\Form\Personnage\DescendantType;
use App\Form\Personnage\PersonnageLigneeType;
use App\Service\DescendanceService;
use App\Form\Personnage\PersonnageLigneeVisibiliteType;
use App\Form\PersonnageBackgroundType;
use App\Security\MultiRolesExpression;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Biographie d'un personnage : background, chronologie et lignée.
 */
#[Route('/personnage', name: 'personnage.')]
final class PersonnageBiographieController extends AbstractPersonnageController
{
    /**
     * Ajoute un background au personnage.
     */
    #[Route('/{personnage}/addBackground', name: 'add.background')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminAddBackgroundAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $background = new PersonnageBackground();

        $background->setPersonnage($personnage);
        $background->setUser($this->getUser());

        $form = $this->createForm(PersonnageBackgroundType::class, $background);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $background = $form->getData();

            $this->entityManager->persist($background);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le background a été sauvegardé.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'biographie'], 303);
        }

        return $this->render('personnage/addBackground.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'background' => $background,
        ]);
    }

    /**
     * Ajoute un evenement de chronologie au personnage.
     */
    #[Route('/{personnage}/addChronologie', name: 'add.chronologie')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminAddChronologieAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $personnageChronologie = new PersonnageChronologie();
        $personnageChronologie->setPersonnage($personnage);

        $form = $this->createForm(PersonnageChronologieType::class, $personnageChronologie)->add('save', SubmitType::class, [
            'label' => 'Valider l\'évènement',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $anneeGN = $form->get('annee')->getData();
            $evenement = $form->get('evenement')->getData();

            $personnageChronologie = new PersonnageChronologie();

            $personnageChronologie->setAnnee($anneeGN);
            $personnageChronologie->setEvenement($evenement);
            $personnageChronologie->setPersonnage($personnage);

            $this->entityManager->persist($personnageChronologie);
            $this->entityManager->flush();

            $this->addFlash('success', 'L\'évènement a été ajouté à la chronologie.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'biographie'], 303);
        }

        return $this->render('personnage/updateChronologie.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'personnageChronologie' => $personnageChronologie,
        ]);
    }

    /**
     * Ajoute une lignée au personnage.
     */
    #[Route('/{personnage}/addDescendant', name: 'add.descendant')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminAddDescendantAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        DescendanceService $descendanceService,
    ): RedirectResponse|Response {
        $form = $this->createForm(DescendantType::class)->add('save', SubmitType::class, [
            'label' => 'Ajouter cet héritier',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $descendanceService->rattacher($personnage, $form->get('heritier')->getData(), $form->get('lignee')->getData(), $form->get('visibilite')->getData());
                $this->addFlash('success', 'L\'héritier a été ajouté.');

                return $this->redirectToRoute(
                    'personnage.detail.tab',
                    [
                        'personnage' => $personnage->getId(),
                        'tab' => 'biographie',
                    ],
                    303,
                );
            } catch (\DomainException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render(
            'personnage/updateLignee.twig',
            [
                'form' => $form->createView(),
                'personnage' => $personnage,
                'titre' => 'Ajouter un héritier',
            ],
            new Response(status: $form->isSubmitted() ? 422 : 200),
        );
    }

    #[Route('/{personnage}/addLignee', name: 'add.lignee')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminAddLigneeAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $personnageLignee = new PersonnageLignee();
        $personnageLignee->setPersonnage($personnage);

        $form = $this->createForm(PersonnageLigneeType::class, $personnageLignee)->add('save', SubmitType::class, [
            'label' => 'Valider les modifications',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $parent1 = $form->get('parent1')->getData();
            $parent2 = $form->get('parent2')->getData();
            $lignee = $form->get('lignee')->getData();

            $personnageLignee->setParent1($parent1);
            $personnageLignee->setParent2($parent2);
            $personnageLignee->setLignee($lignee);

            $this->entityManager->persist($personnageLignee);
            $this->entityManager->flush();

            $this->addFlash('success', 'La lignée a été ajoutée.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'biographie'], 303);
        }

        return $this->render('personnage/updateLignee.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'lignee' => $personnageLignee,
        ]);
    }

    /**
     * Règle la visibilité des deux liens d'une filiation existante (les parents ne changent pas ici).
     */
    #[Route('/{personnage}/lignee/{personnageLignee}/update', name: 'update.lignee', methods: ['GET', 'POST'])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateLigneeAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnageLignee $personnageLignee,
    ): RedirectResponse|Response {
        if ($personnageLignee->getPersonnage()?->getId() !== $personnage->getId()) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(PersonnageLigneeVisibiliteType::class, $personnageLignee)->add('save', SubmitType::class, [
            'label' => 'Valider les modifications',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', 'La visibilité de la filiation a été modifiée.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'biographie'], 303);
        }

        return $this->render('personnage/updateLignee.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'lignee' => $personnageLignee,
            'edition' => true,
        ]);
    }

    #[Route('/{personnage}/background/{background}/delete', name: 'delete.background', requirements: [
        'personnage' => Requirement::DIGITS,
        'background' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminDeleteBackgroundAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnageBackground $background,
    ): RedirectResponse|Response {
        return $this->genericDelete(
            $background,
            'Supprimer un background',
            'La background a été supprimé',
            $this->generateUrl('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'biographie']),
            [
                // it's an admin view, do not need to test role for this breadcrumb
                ['route' => $this->generateUrl('personnage.list'), 'name' => 'Liste des personnages'],
                [
                    'route' => $this->generateUrl('personnage.detail', ['personnage' => $personnage->getId()]),
                    'name' => $personnage->getPublicName(),
                ],
                ['name' => 'Supprimer un background'],
            ],
        );
    }

    /**
     * Retire un évènement d'un personnage.
     */
    #[Route('/{personnage}/chronologie/{personnageChronologie}/delete', name: 'delete.chronologie', requirements: [
        'personnage' => Requirement::DIGITS,
        'personnageChronologie' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminDeleteChronologieAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnageChronologie $personnageChronologie,
    ): RedirectResponse|Response {
        return $this->genericDelete(
            $personnageChronologie,
            'Supprimer une chronologie',
            'La chronologie a été supprimée',
            $this->generateUrl('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'biographie']),
            [
                // it's an admin view, do not need to test role for this breadcrumb
                ['route' => $this->generateUrl('personnage.list'), 'name' => 'Liste des personnages'],
                [
                    'route' => $this->generateUrl('personnage.detail', ['personnage' => $personnage->getId()]),
                    'name' => $personnage->getPublicName(),
                ],
                ['name' => 'Supprimer une chronologie'],
            ],
            content: \sprintf('<strong>%s</strong>: %s', $personnageChronologie->getAnnee(), $personnageChronologie->getEvenement()),
        );
    }

    /**
     * Retire une lignée d'un personnage.
     */
    #[Route('/{personnage}/lignee/{personnageLignee}/delete', name: 'delete.lignee', requirements: [
        'personnage' => Requirement::DIGITS,
        'personnageLignee' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminDeleteLigneeAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnageLignee $personnageLignee,
    ): RedirectResponse|Response {
        if ($personnageLignee->getPersonnage()?->getId() !== $personnage->getId()) {
            throw $this->createNotFoundException();
        }

        return $this->genericDelete(
            $personnageLignee,
            'Supprimer une lignée',
            'La lignée a été supprimée',
            $this->generateUrl('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'biographie']),
            [
                // it's an admin view, do not need to test role for this breadcrumb
                ['route' => $this->generateUrl('personnage.list'), 'name' => 'Liste des personnages'],
                [
                    'route' => $this->generateUrl('personnage.detail', ['personnage' => $personnage->getId()]),
                    'name' => $personnage->getPublicName(),
                ],
                ['name' => 'Supprimer une lignée'],
            ],
            content: $personnageLignee->getParent1()?->getIdName() . ' & ' . $personnageLignee->getParent2()?->getIdName(),
        );
    }

    /**
     * Modifie le background d'un personnage.
     */
    #[Route('/{personnage}/background/{background}/update', name: 'update.background', requirements: [
        'personnage' => Requirement::DIGITS,
        'background' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateBackgroundAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnageBackground $background,
    ): RedirectResponse|Response {
        $form = $this->createForm(PersonnageBackgroundType::class, $background);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $background = $form->getData();

            $this->entityManager->persist($background);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le background a été sauvegardé.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'biographie'], 303);
        }

        return $this->render('personnage/updateBackground.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'background' => $background,
        ]);
    }
}
