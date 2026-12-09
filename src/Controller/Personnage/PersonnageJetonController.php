<?php

declare(strict_types=1);

namespace App\Controller\Personnage;

use App\Controller\AbstractPersonnageController;
use App\Entity\Personnage;
use App\Entity\PersonnageChronologie;
use App\Entity\PersonnageHasToken;
use App\Entity\PersonnageTrigger;
use App\Entity\Token;
use App\Enum\ChronologyType;
use App\Enum\Role;
use App\Enum\TriggerType;
use App\Form\Personnage\PersonnageJetonType;
use App\Form\TriggerDeleteType;
use App\Form\TriggerType as TriggerFormType;
use App\Security\MultiRolesExpression;
use App\Service\JetonAgeService;
use SensitiveParameter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Triggers et jetons d'un personnage.
 */
#[Route('/personnage', name: 'personnage.')]
final class PersonnageJetonController extends AbstractPersonnageController
{
    /**
     * Ajoute un trigger.
     */
    #[Route('/{personnage}/addTrigger', name: 'trigger.add')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminTriggerAddAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $trigger = new PersonnageTrigger();
        $trigger->setPersonnage($personnage);
        $trigger->setDone(false);

        $form = $this->createForm(TriggerFormType::class, $trigger)->add('save', SubmitType::class, [
            'label' => 'Valider les modifications',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var PersonnageTrigger $trigger */
            $trigger = $form->getData();

            if (TriggerType::FRUITS_ET_LEGUMES === $trigger->getTag()) {
                $annee = $personnage->getLastParticipantGn()?->getDateJeu() ?? 1000;
                $personnageChronologie = new PersonnageChronologie();
                $personnageChronologie->setEvenement(ChronologyType::FRUITS_AND_VEGETABLES->value);
                $personnageChronologie->setAnnee($annee);
                $personnageChronologie->setPersonnage($personnage);
                $this->entityManager->persist($personnageChronologie);
            }

            $this->entityManager->persist($trigger);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le déclencheur a été ajouté.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/addTrigger.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    /**
     * Dé-Selection du personnage courant.
     */
    // TODO ?
    /**
     * Supprime un trigger.
     */
    #[Route('/{personnage}/trigger/{trigger}/delete', name: 'trigger.delete', requirements: [
        'personnage' => Requirement::DIGITS,
        'trigger' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function triggerDeleteAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnageTrigger $trigger,
    ): RedirectResponse|Response {
        $form = $this->createForm(TriggerDeleteType::class, $trigger)->add('save', SubmitType::class, [
            'label' => 'Valider les modifications',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $trigger = $form->getData();

            $trigger->consume('Supprimé par un orga');
            $this->entityManager->flush();

            $this->addFlash('success', 'Le déclencheur a été supprimé.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'competences'], 303);
        }

        return $this->render('personnage/deleteTrigger.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'trigger' => $trigger,
        ]);
    }

    /**
     * Pose un jeton modifiant l'âge ou l'espérance de vie du personnage.
     */
    #[Route('/{personnage}/addToken', name: 'token.add', methods: ['GET', 'POST'])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminTokenAddAction(Request $request, #[MapEntity] Personnage $personnage, JetonAgeService $jetonAgeService): Response
    {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this->createForm(PersonnageJetonType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{token: Token, anneesAge: ?int, anneesEsperance: ?int, motif: ?string} $data */
            $data = $form->getData();
            $mort = $jetonAgeService->poser($personnage, $data['token'], $data['anneesAge'], $data['anneesEsperance'], $data['motif']);

            $this->addFlash('success', 'Le jeton ' . $data['token']->getLabel() . ' a été posé.');
            if ($mort) {
                $this->addFlash('warning', 'Le personnage est mort de vieillesse.');
            }

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'competences'], 303);
        }

        return $this->render('personnage/jeton.twig', [
            'personnage' => $personnage,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Retire un jeton d'un personnage et annule son effet.
     */
    #[Route('/{personnage}/deleteToken/{personnageHasToken}', name: 'token.delete', methods: ['POST'])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    #[IsCsrfTokenValid(new Expression('"personnage_token_delete_" ~ args["personnageHasToken"].getId()'))]
    public function adminTokenDeleteAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        #[SensitiveParameter]
        PersonnageHasToken $personnageHasToken,
        JetonAgeService $jetonAgeService,
    ): RedirectResponse {
        if ($personnageHasToken->getPersonnage() !== $personnage) {
            throw $this->createNotFoundException('Ce jeton appartient à un autre personnage.');
        }

        if ($r = $this->checkPersonnageGroupeLock($personnage, $this->getParticipant($personnage, $request))) {
            return $r;
        }

        $jetonAgeService->retirer($personnageHasToken);
        $this->addFlash('success', 'Le jeton a été retiré.');

        return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'competences'], 303);
    }
}
