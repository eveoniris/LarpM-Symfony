<?php

declare(strict_types=1);

namespace App\Controller\Personnage;

use App\Controller\AbstractPersonnageController;
use App\Entity\Bonus;
use App\Entity\Personnage;
use App\Entity\PersonnageBonus;
use App\Enum\LogActionType;
use App\Enum\PersonnageBonusSource;
use App\Enum\Role;
use App\Enum\Status;
use App\Repository\BonusRepository;
use App\Security\MultiRolesExpression;
use App\Service\PersonnageRessourceService;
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
 * Bonus donnés directement à un personnage par un scénariste (source MANUEL).
 *
 * Les effets passent par PersonnageRessourceService::getAllBonus, comme les autres bonus.
 */
#[Route('/personnage', name: 'personnage.')]
final class PersonnageBonusController extends AbstractPersonnageController
{
    #[Route('/{personnage}/bonus/add', name: 'bonus.add', requirements: ['personnage' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function addAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        BonusRepository $bonusRepository,
        PersonnageRessourceService $personnageRessourceService,
    ): RedirectResponse|Response {
        $verrou = $this->checkPersonnageGroupeLock($personnage, $this->getParticipant($personnage, $request));
        if ($verrou instanceof RedirectResponse) {
            return $verrou;
        }

        $form = $this
            ->createFormBuilder()
            ->add('bonus', EntityType::class, [
                'required' => true,
                'label' => 'Bonus à donner au personnage',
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

            if ($this->dejaDonne($personnage, $bonus)) {
                $this->addFlash('warning', 'Ce personnage a déjà reçu ce bonus.');

                return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
            }

            // Déjà reçu par une autre source (espèce, origine, groupe, merveille) : la ligne reste utile si cette source disparaît.
            if ($personnageRessourceService->getAllBonus($personnage)->containsKey((int) $bonus->getId())) {
                $this->addFlash('info', 'Ce personnage bénéficie déjà de ce bonus par une autre source : il ne se cumule pas.');
            }

            $personnageBonus = (new PersonnageBonus())
                ->setPersonnage($personnage)
                ->setBonus($bonus)
                ->setSource(PersonnageBonusSource::MANUEL)
                ->setStatus(Status::ACTIVE)
                ->setCreationDate(new DateTime());
            $personnage->addPersonnageBonus($personnageBonus);

            $this->entityManager->persist($personnageBonus);
            $this->log(['personnage' => $personnage->getId(), 'bonus' => $bonus->getId(), 'titre' => $bonus->getTitre()], LogActionType::BONUS_PERSONNAGE_ADD);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le bonus a été donné au personnage.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/updateBonus.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    /**
     * Retire un bonus donné par un scénariste. Les bonus d'espèce ou d'origine ne passent pas par ici.
     */
    #[Route(
        '/{personnage}/bonus/{personnageBonus}/delete',
        name: 'bonus.delete',
        requirements: [
            'personnage' => Requirement::DIGITS,
            'personnageBonus' => Requirement::DIGITS,
        ],
        methods: ['GET', 'POST'],
    )]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function deleteAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnageBonus $personnageBonus,
    ): RedirectResponse|Response {
        if ($personnageBonus->getPersonnage()?->getId() !== $personnage->getId() || PersonnageBonusSource::MANUEL !== $personnageBonus->getSource()) {
            throw $this->createNotFoundException();
        }

        $verrou = $this->checkPersonnageGroupeLock($personnage, $this->getParticipant($personnage, $request));
        if ($verrou instanceof RedirectResponse) {
            return $verrou;
        }

        return $this->genericDelete(
            $personnageBonus,
            'Retirer un bonus',
            'Le bonus a été retiré du personnage',
            $this->generateUrl('personnage.detail', ['personnage' => $personnage->getId()]),
            [
                ['route' => $this->generateUrl('personnage.list'), 'name' => 'Liste des personnages'],
                [
                    'route' => $this->generateUrl('personnage.detail', ['personnage' => $personnage->getId()]),
                    'name' => $personnage->getPublicName(),
                ],
                ['name' => 'Retirer un bonus'],
            ],
            content: (string) $personnageBonus->getBonus()?->getTitre(),
        );
    }

    /**
     * La contrainte unique (personnage, bonus, territoire) ne joue pas quand territoire est NULL : on vérifie ici.
     */
    private function dejaDonne(Personnage $personnage, Bonus $bonus): bool
    {
        foreach ($personnage->getPersonnageBonus() as $existant) {
            if (PersonnageBonusSource::MANUEL !== $existant->getSource()) {
                continue;
            }

            if ($existant->getBonus()?->getId() === $bonus->getId()) {
                return true;
            }
        }

        return false;
    }
}
