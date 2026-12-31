<?php

declare(strict_types=1);

namespace App\Controller\Personnage;

use App\Controller\AbstractPersonnageController;
use App\Entity\Connaissance;
use App\Entity\Personnage;
use App\Entity\Technologie;
use App\Enum\CompetenceFamilyType;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Enum\TriggerType;
use App\Repository\ConnaissanceRepository;
use App\Repository\TechnologieRepository;
use App\Security\MultiRolesExpression;
use App\Service\PagerService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Connaissances et technologies d'un personnage.
 */
#[Route('/personnage', name: 'personnage.')]
final class PersonnageConnaissanceController extends AbstractPersonnageController
{
    /**
     * Ajoute une connaissance à un personnage.
     */
    #[Route('/{personnage}/connaissance/{connaissance}/add', name: 'add.connaissance')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminAddConnaissanceAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Connaissance $connaissance,
    ): RedirectResponse {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $this->log([
            'personnage_id' => $personnage->getId(),
            'connaissance_id' => $connaissance->getId(),
        ], LogActionType::ADD_CONNAISSANCE);

        $personnage->addConnaissance($connaissance);
        $this->entityManager->flush();

        $this->addFlash('success', $connaissance->getLabel() . ' ' . $connaissance->getNiveau() . ' a été ajouté.');

        return $this->redirectToRoute('personnage.update.connaissance', ['personnage' => $personnage->getId(), 303]);
    }

    /**
     * Ajoute une technologie à un personnage.
     */
    #[Route('/{personnage}/technologie/{technologie}/add', name: 'add.technologie')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminAddTechnologieAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Technologie $technologie,
    ): RedirectResponse {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $personnage->addTechnologie($technologie);

        $this->entityManager->flush();

        $this->addFlash('success', $technologie->getLabel() . ' a été ajoutée.');

        return (
            $this->redirectToReferer($request) ?? $this->redirectToRoute('personnage.update.technologie', [
                'personnage' => $personnage->getId(),
                303,
            ])
        );
    }

    /**
     * Choix d'une technologie.
     */
    #[Route('/{personnage}/technologie', name: 'technologie')]
    public function technologieAction(Request $request, #[MapEntity] Personnage $personnage): RedirectResponse|Response
    {
        $this->hasAccess($personnage, [Role::ORGA, Role::ADMIN, Role::SCENARISTE]);

        if (!$personnage->hasTrigger('TECHNOLOGIE')) {
            $this->addFlash('error', 'Désolé, vous ne pouvez pas choisir de technologie supplémentaire.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $technologies = $this->personnageService->getAvailableTechnologies($personnage);

        $form = $this->createFormBuilder()->add('technologies', ChoiceType::class, [
            'required' => true,
            'label' => 'Choisissez votre technologie',
            'multiple' => false,
            'expanded' => true,
            'choices' => $technologies,
            'choice_label' => 'label',
        ])->add('save', SubmitType::class, ['label' => 'Valider votre technologie'])->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            /** @var Technologie $technologie */
            $technologie = $data['technologies'];

            // Ajout de la technologie au personnage
            $personnage->addTechnologie($technologie);
            $this->entityManager->persist($personnage);

            // suppression du trigger
            $trigger = $personnage->getTrigger(TriggerType::TECHNOLOGIE);
            $trigger?->consume((string) $technologie, choixId: $technologie->getId());

            $this->entityManager->flush();

            $this->addFlash('success', 'Vos modifications ont été enregistrées.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId(), 'tab' => 'competence'], 303);
        }

        return $this->render('personnage/technologie.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'technologies' => $technologies,
        ]);
    }

    /**
     * Obtenir le document lié à une technologie.
     */
    #[Route('/{personnage}/technologie/{technologie}/document', name: 'technologie.document')]
    public function technologieDocumentAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Technologie $technologie,
    ): BinaryFileResponse|RedirectResponse {
        $this->hasAccess($personnage, [Role::ORGA, Role::ADMIN, Role::SCENARISTE]);

        if (!$personnage->isKnownTechnologie($technologie)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette technologie !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->sendDocument($technologie);
    }

    #[Route('/{personnage}/connaissance/{connaissance}', name: 'connaissance.detail', requirements: [
        'connaissance' => Requirement::DIGITS,
    ])]
    public function connaissanceDetailAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Connaissance $connaissance,
    ): Response {
        $this->hasAccess($personnage);
        if (!$personnage->isKnownConnaissance($connaissance)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette connaissance !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('connaissance/detail.twig', [
            'connaissance' => $connaissance,
        ]);
    }

    #[Route('/{personnage}/connaissance/{connaissance}/document', name: 'connaissance.document', requirements: [
        'connaissance' => Requirement::DIGITS,
    ])]
    public function connaissanceDocumentAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Connaissance $connaissance,
    ): Response {
        $this->hasAccess($personnage);
        if (!$personnage->isKnownConnaissance($connaissance)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette connaissance !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->sendDocument($connaissance);
    }

    /**
     * Retire une connaissance à un personnage.
     */
    #[Route('/{personnage}/connaissance/{connaissance}/delete', name: 'delete.connaissance')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminRemoveConnaissanceAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Connaissance $connaissance,
    ): RedirectResponse {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $this->log([
            'personnage_id' => $personnage->getId(),
            'connaissance_id' => $connaissance->getId(),
        ], LogActionType::ADD_CONNAISSANCE);

        $personnage->removeConnaissance($connaissance);
        $this->entityManager->flush();

        $this->addFlash('success', $connaissance->getLabel() . ' ' . $connaissance->getNiveau() . ' a été retiré.');

        return (
            $this->redirectToReferer($request) ?? $this->redirectToRoute('personnage.update.connaissance', [
                'personnage' => $personnage->getId(),
                303,
            ])
        );
    }

    /**
     * Retire une technologie à un personnage.
     */
    #[Route('/{personnage}/technologie/{technologie}/delete', name: 'delete.technologie')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminRemoveTechnologieAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Technologie $technologie,
    ): RedirectResponse {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $personnage->removeTechnologie($technologie);

        $this->entityManager->flush();

        $this->addFlash('success', $technologie->getLabel() . ' a été retirée.');

        return (
            $this->redirectToReferer($request) ?? $this->redirectToRoute('personnage.update.technologie', [
                'personnage' => $personnage->getId(),
                303,
            ])
        );
    }

    /**
     * Affiche la liste des connaissances pour modification.
     */
    #[Route('/{personnage}/updateConnaissance', name: 'update.connaissance')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateConnaissanceAction(
        Request $request,
        PagerService $pagerService,
        #[MapEntity]
        Personnage $personnage,
        ConnaissanceRepository $connaissanceRepository,
    ): Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $pagerService->setRequest($request)->setRepository($connaissanceRepository)->setLimit(50);

        return $this->render('personnage/updateConnaissance.twig', [
            'personnage' => $personnage,
            'pagerService' => $pagerService,
            'paginator' => $connaissanceRepository->searchPaginated($pagerService),
        ]);
    }

    /**
     * Modification des technologies d'un personnage.
     */
    #[Route('/{personnage}/updateTechnologie', name: 'update.technologie')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateTechnologieAction(
        Request $request,
        PagerService $pagerService,
        #[MapEntity]
        Personnage $personnage,
        TechnologieRepository $technologieRepository,
    ): Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $pagerService->setRequest($request)->setRepository($technologieRepository)->setLimit(50);

        $competences = $personnage->getCompetences();

        $errorLevel = 1;
        $message = $personnage->getNom() . " n'est pas au moins Initié en Artisanat.";
        $limit = 1;
        foreach ($competences as $competence) {
            if (CompetenceFamilyType::CRAFTSMANSHIP->value !== $competence->getCompetenceFamily()?->getCompetenceFamilyType()?->value) {
                continue;
            }

            if ($competence->getLevel()?->getIndex() >= 2) {
                $message = false;
                $errorLevel = 0;
            }

            if (3 === $competence->getLevel()?->getIndex()) {
                ++$limit;
            }

            if ($competence->getLevel()?->getIndex() >= 4) {
                $limit += 1000;
            }
        }

        if (\count($personnage->getTechnologies()) >= $limit) {
            $errorLevel = 2;
            $message = $personnage->getNom() . ' connait déjà au moins ' . $limit . ' Technologie(s).';
        }

        return $this->render('personnage/updateTechnologie.twig', [
            'errorLevel' => $errorLevel,
            'personnage' => $personnage,
            'message' => $message,
            'pagerService' => $pagerService,
            'paginator' => $technologieRepository->searchPaginated($pagerService),
        ]);
    }
}
