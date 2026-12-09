<?php

declare(strict_types=1);

namespace App\Controller\Personnage;

use App\Controller\AbstractPersonnageController;
use App\Entity\Competence;
use App\Entity\Gn;
use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Entity\PersonnageApprentissage;
use App\Enum\Role;
use App\Repository\GnRepository;
use App\Repository\PersonnageApprentissageRepository;
use App\Security\MultiRolesExpression;
use App\Service\PersonnageService;
use DateTime;
use Doctrine\DBAL\Types\IntegerType;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Compétences et apprentissages d'un personnage.
 */
#[Route('/personnage', name: 'personnage.')]
final class PersonnageCompetenceController extends AbstractPersonnageController
{
    #[Route('/{personnage}/competence/add', name: 'add.competence')]
    #[IsGranted(Role::USER->value)]
    public function addCompetenceAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        PersonnageService $personnageService,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage, [Role::SCENARISTE, Role::ORGA]);

        $participant = $this->getParticipant($personnage, $request);

        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }
        $availableCompetences = $personnageService->getAvailableCompetences($personnage, $this->isGranted(Role::SCENARISTE->value) || $this->isGranted(Role::ORGA->value));
        $referer = $request->headers->get('referer');

        if (0 === $availableCompetences->count()) {
            $this->addFlash('error', 'Désolé, il n\'y a plus de compétence disponible.');

            if (!$referer || str_starts_with($referer, $request->getUri())) {
                $this->redirect($referer, 303);
            }

            return $this->redirectToRoute('homepage', [], 303);
        }

        // construit le tableau de choix et les données utilisées par la modale de confirmation
        $choices = [];
        $choiceAttrs = [];
        foreach ($availableCompetences as $competence) {
            $cout = $personnageService->getCompetenceCout($personnage, $competence);
            $choices[$competence->getLabel() . ' (cout : ' . $cout . ' xp)'] = $competence->getId();
            $choiceAttrs[$competence->getId()] = [
                'data-label' => (string) $competence->getCompetenceFamily()?->getLabel(),
                'data-niveau' => (string) $competence->getLevel()?->getLabel(),
                'data-cout' => (string) $cout,
            ];
        }

        $form = $this
            ->createFormBuilder()
            ->add('id', ChoiceType::class, [
                'label' => 'Choisissez une nouvelle compétence',
                'choices' => $choices,
                'choice_attr' => static fn (int $id): array => $choiceAttrs[$id] ?? [],
                'placeholder' => '— Choisir une compétence —',
                'required' => true,
                'constraints' => [new NotBlank(message: 'Veuillez choisir une compétence.')],
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Ajouter la compétence',
                'attr' => ['class' => 'btn btn-secondary'],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $competenceId = $form->get('id')->getData();
            $competence = $this->entityManager->find(Competence::class, $competenceId);

            $service = null;

            if (!$competence) {
                $form->addError(new FormError('Competence not found'));
            } else {
                $service = $personnageService->addCompetence($personnage, $competence, false);
            }

            if (!$service->hasErrors()) {
                $this->addFlash('success', 'Votre personnage a été sauvegardé.');

                return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'competences'], 303);
            }

            $form->get('id')->addError(new FormError($service->getErrorsAsString()));
        }

        return $this->render('personnage/competence.twig', [
            'form' => $form->createView(),
            'isAdmin' => $this->isGranted(Role::ADMIN->value) || $this->isGranted(Role::SCENARISTE->value),
            'personnage' => $personnage,
            'participant' => $participant,
            'competences' => $availableCompetences,
        ]);
    }

    /**
     * Selection du personnage courant.
     */
    // TODO permet à un USER de choisir son personnage ACTIF
    /**
     * Retire la dernière compétence acquise par un personnage.
     */
    #[Route('/{personnage}/deleteCompetence', name: 'delete.competence')]
    #[IsGranted(Role::SCENARISTE->value)]
    public function removeCompetenceAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        PersonnageService $personnageService,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $lastCompetence = $personnageService->getLastCompetence($personnage);

        if (!$lastCompetence) {
            $this->addFlash('error', 'Désolé, le personnage n\'a pas encore acquis de compétences');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'competences'], 303);
        }

        $competence = new Competence();
        $form = $this
            ->createFormBuilder($competence)
            ->add('save', SubmitType::class, [
                'label' => 'Retirer la compétence',
                'attr' => [
                    'class' => 'btn btn-secondary',
                ],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $personnageService->removeCompetence($personnage, $lastCompetence);

            $this->addFlash('success', 'La compétence a été retirée');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'competences'], 303);
        }

        return $this->render('personnage/removeCompetence.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'competence' => $lastCompetence,
        ]);
    }

    #[Route('/{personnage}/apprentissage', name: 'apprentissage', requirements: ['personnage' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function apprentissageAddAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        PersonnageService $personnageService,
        PersonnageApprentissageRepository $personnageApprentissageRepository,
    ): RedirectResponse|Response {
        $availableCompetences = $personnageService->getApprentissageCompetences($personnage);

        $formBuilder = $this->createFormBuilder()->add('enseignant', EntityType::class, [
            'required' => true,
            'multiple' => false,
            'error_bubbling' => false,
            'autocomplete' => true,
            'label' => 'Enseignant',
            'class' => Personnage::class,
            'choice_label' => static fn (Personnage $personnage) => $personnage->getIdName(),
        ])->add('competence', ChoiceType::class, [
            'required' => true,
            'multiple' => false,
            'autocomplete' => true,
            'label' => 'Compétence étudiée',
            'choices' => $availableCompetences,
            'choice_label' => static fn (Competence $competence) => $competence->getLabel(),
        ]);

        /** @var GnRepository $gnRepository */
        $gnRepository = $this->entityManager->getRepository(Gn::class);
        $gns = $gnRepository->findAll(); // ordered by date_debut DESC

        if (empty($gns)) {
            $formBuilder->add('annee', IntegerType::class, [
                'required' => true,
                'label' => "Année de l'apprentissage",
            ]);
        } else {
            // nextGn = dernier GN actif (prochain opus), lastGn = dernier GN joué et fermé
            /** @var ?Gn $nextGn */
            $nextGn = null;
            /** @var ?Gn $lastGn */
            $lastGn = null;
            foreach ($gns as $gn) {
                if ($gn->isInter()) {
                    continue;
                }
                if ($nextGn === null && $gn->getActif()) {
                    $nextGn = $gn;
                } elseif ($lastGn === null && !$gn->getActif()) {
                    $lastGn = $gn;
                }
                if ($nextGn !== null && $lastGn !== null) {
                    break;
                }
            }
            // Fallbacks si un seul GN existe ou si aucun actif/inactif trouvé
            if ($nextGn === null) {
                $nextGn = $gns[0];
            }
            if ($lastGn === null) {
                foreach ($gns as $gn) {
                    if (!$gn->isInter() && $gn !== $nextGn) {
                        $lastGn = $gn;
                        break;
                    }
                }
            }

            if ($lastGn !== null) {
                $hasApprentissage = $personnageApprentissageRepository->hasApprentissage($personnage, $lastGn->getDateJeu(), $nextGn->getDateJeu());

                if ($hasApprentissage) {
                    $this->addFlash('error', 'Le personnage a déjà fait un apprentissage sur cette période. Il doit attendre le prochain opus pour en faire un nouveau.');

                    return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
                }
            }

            $endDate = $nextGn->getDateJeu() ?? $lastGn?->getDateJeu() ?? (int) date('Y');
            $startDate = $lastGn?->getDateJeu() ?? ($endDate - 5);

            // Construire les choix avec les années comme clés et valeurs, puis appliquer les labels
            $years = range($startDate, $endDate);
            $dateChoices = [];
            foreach ($years as $year) {
                if ($year === $startDate && $lastGn !== null) {
                    $label = $startDate . ' - ' . $lastGn->getLabel();
                } elseif ($year === $endDate) {
                    $gnLabel = $nextGn->getLabel() ?: 'prochain opus';
                    $label = $endDate . ' - ' . $gnLabel;
                } else {
                    $label = (string) $year;
                }
                $dateChoices[$label] = $year;
            }

            $formBuilder->add('annee', ChoiceType::class, [
                'required' => true,
                'choices' => $dateChoices,
                'label' => "Année de l'apprentissage",
            ]);
        }

        $form = $formBuilder->add('apprentissage', SubmitType::class, [
            'label' => 'Valider',
            'attr' => ['class' => 'btn btn-secondary'],
        ])->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            /** @var Personnage $enseignant */
            $enseignant = $data['enseignant'];
            $competence = $data['competence'];
            $annee = $data['annee'];

            if (!$this->personnageService->canTeachCompetence($enseignant, $competence)) {
                $form->addError(new FormError(\sprintf(
                    "L'enseignant: %s. Ne peut pas enseigner %s. Il doit pour cela connaitre la compétence au moins au niveau expert.",
                    $enseignant->getIdName(),
                    $competence->getLabel(),
                )));
            }

            if (!$availableCompetences->contains($competence)) {
                $form->addError(new FormError(\sprintf(
                    'La compétence %s ne fait pas partie des compétences actuellement accessibles pour le personnage %s',
                    $competence->getLabel(),
                    $personnage->getIdName(),
                )));
            }

            if ($form->isValid()) {
                $personnageApprentissage = new PersonnageApprentissage();
                $personnageApprentissage->setPersonnage($personnage);
                $personnageApprentissage->setEnseignant($enseignant);
                $personnageApprentissage->setCompetence($competence);
                $personnageApprentissage->setCreatedAt(new DateTime());
                $personnageApprentissage->setDateEnseignement($annee);

                $logAction = new LogAction();
                $logAction->setUser($this->getUser());
                $logAction->setDate(new DateTime());
                $logAction->setType('Apprentissage');
                $logAction->setData([...$personnageApprentissage->toLog(), 'competence_id' => $competence->getId()]);

                $this->entityManager->persist($logAction);
                $this->entityManager->persist($personnageApprentissage);
                $this->entityManager->flush();

                $this->addFlash('success', "l'apprentissage a été ajouté");

                return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'competences'], 303);
            }
        }

        return $this->render(
            'personnage/apprentissage.twig',
            [
                'personnage' => $personnage,
                'form' => $form->createView(),
            ],
            new Response(null, !$form->isSubmitted() || $form->isValid() ? 200 : 422),
        );
    }

    #[Route('/{personnage}/apprentissage/{apprentissage}/delete', name: 'apprentissage.delete', requirements: [
        'personnage' => Requirement::DIGITS,
        'apprentissage' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function apprentissageDeleteAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnageApprentissage $apprentissage,
    ): RedirectResponse|Response {
        if ($apprentissage->getDateUsage()) {
            $this->addFlash('error', 'Attention cet apprentissage a déjà été utilisé pour apprendre la compétence');
        }

        return $this->genericDelete(
            $apprentissage,
            'Supprimer un apprentissage',
            "L'apprentissage a été supprimé",
            $this->generateUrl('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'competences']),
            [
                // it's an admin view, do not need to test role for this breadcrumb
                ['route' => $this->generateUrl('personnage.list'), 'name' => 'Liste des personnages'],
                [
                    'route' => $this->generateUrl('personnage.detail', ['personnage' => $personnage->getId()]),
                    'name' => $personnage->getPublicName(),
                ],
                ['name' => 'Supprimer un apprentissage'],
            ],
        );
    }

    #[Route('/{personnage}/apprentissage/{apprentissage}/detail', name: 'apprentissage.detail', requirements: [
        'personnage' => Requirement::DIGITS,
        'apprentissage' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function apprentissageDetailAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnageApprentissage $apprentissage,
    ): RedirectResponse|Response {
        return $this->render('personnage/apprentissage_detail.twig', [
            'personnage' => $personnage,
            'apprentissage' => $apprentissage,
        ]);
    }

    /**
     * Detail d'une competence.
     */
    #[Route('/{personnage}/competence/{competence}/detail', name: 'competence.detail')]
    public function competenceDetailAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Competence $competence,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage);

        if (!$personnage->isKnownCompetence($competence)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette compétence !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('competence/detail.twig', [
            'competence' => $competence,
            'personnage' => $personnage,
            'filename' => $competence->getPrintLabel(),
        ]);
    }

    /**
     * Obtenir le document lié à une competence.
     */
    #[Route('/{personnage}/competence/{competence}/document', name: 'competence.document')]
    public function competenceDocumentAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Competence $competence,
    ): BinaryFileResponse|RedirectResponse {
        $this->hasAccess($personnage);

        if (!$personnage->isKnownCompetence($competence)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette compétence !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $documentUrl = (string) $competence->getDocumentUrl();
        $filename = (string) $this->getParameter('kernel.project_dir') . '/private/doc/' . $documentUrl;
        if ('' === $documentUrl || !is_file($filename)) {
            throw $this->createNotFoundException('Document de compétence introuvable.');
        }

        $file = new File($filename);

        $printLabel = $competence->getPrintLabel();

        return $this->file($file, (is_array($printLabel) ? implode(' ', $printLabel) : (string) $printLabel) . '.pdf', ResponseHeaderBag::DISPOSITION_INLINE);
    }
}
