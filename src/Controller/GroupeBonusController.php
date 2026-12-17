<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Bonus;
use App\Entity\Groupe;
use App\Entity\GroupeBonus;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Enum\Status;
use App\Repository\BonusRepository;
use DateTime;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Bonus donnés à un groupe par un scénariste.
 *
 * Ils s'appliquent à tous les membres dont la dernière participation est dans un GroupeGn de ce groupe
 * (GroupeService::getGroupeBonus, lu par PersonnageRessourceService::getAllBonus).
 */
#[Route('/groupe', name: 'groupe.')]
#[IsGranted(Role::SCENARISTE->value)]
final class GroupeBonusController extends AbstractController
{
    #[Route('/{groupe}/bonus/add', name: 'bonus.add', requirements: ['groupe' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function addAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
        BonusRepository $bonusRepository,
    ): RedirectResponse|Response {
        $verrou = $this->checkGroupeLocked($groupe);
        if ($verrou instanceof RedirectResponse) {
            return $verrou;
        }

        $form = $this
            ->createFormBuilder()
            ->add('bonus', EntityType::class, [
                'required' => true,
                'label' => 'Bonus à donner au groupe',
                'class' => Bonus::class,
                'choices' => $bonusRepository->findBy([], ['titre' => 'ASC']),
                'choice_label' => static fn (Bonus $bonus): string => (string) $bonus->getTitre(),
                'placeholder' => 'Choisissez un bonus',
                'autocomplete' => true,
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Donner le bonus',
                'attr' => ['class' => 'btn btn-secondary'],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Bonus $bonus */
            $bonus = $form->get('bonus')->getData();

            if ($this->dejaDonne($groupe, $bonus)) {
                $this->addFlash('warning', 'Ce groupe a déjà reçu ce bonus.');

                return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()], 303);
            }

            $groupeBonus = (new GroupeBonus())
                ->setGroupe($groupe)
                ->setBonus($bonus)
                ->setStatus(Status::ACTIVE)
                ->setCreationDate(new DateTime());
            $groupe->addGroupeBonus($groupeBonus);

            $this->entityManager->persist($groupeBonus);
            $this->log(['groupe' => $groupe->getId(), 'bonus' => $bonus->getId(), 'titre' => $bonus->getTitre()], LogActionType::BONUS_GROUPE_ADD);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le bonus a été donné au groupe : il s\'applique à ses membres.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()], 303);
        }

        return $this->render('groupe/bonus_add.twig', [
            'form' => $form->createView(),
            'groupe' => $groupe,
        ]);
    }

    #[Route(
        '/{groupe}/bonus/{groupeBonus}/delete',
        name: 'bonus.delete',
        requirements: [
            'groupe' => Requirement::DIGITS,
            'groupeBonus' => Requirement::DIGITS,
        ],
        methods: ['GET', 'POST'],
    )]
    public function deleteAction(
        #[MapEntity]
        Groupe $groupe,
        #[MapEntity]
        GroupeBonus $groupeBonus,
    ): RedirectResponse|Response {
        if ($groupeBonus->getGroupe()?->getId() !== $groupe->getId()) {
            throw $this->createNotFoundException();
        }

        $verrou = $this->checkGroupeLocked($groupe);
        if ($verrou instanceof RedirectResponse) {
            return $verrou;
        }

        return $this->genericDelete(
            $groupeBonus,
            'Retirer un bonus du groupe',
            'Le bonus a été retiré du groupe',
            $this->generateUrl('groupe.detail', ['groupe' => $groupe->getId()]),
            [
                ['route' => $this->generateUrl('groupe.list'), 'name' => 'Liste des groupes'],
                ['route' => $this->generateUrl('groupe.detail', ['groupe' => $groupe->getId()]), 'name' => $groupe->getNom()],
                ['name' => 'Retirer un bonus'],
            ],
            content: (string) $groupeBonus->getBonus()?->getTitre(),
        );
    }

    private function dejaDonne(Groupe $groupe, Bonus $bonus): bool
    {
        foreach ($groupe->getGroupeBonus() as $existant) {
            if ($existant->getBonus()?->getId() === $bonus->getId()) {
                return true;
            }
        }

        return false;
    }
}
