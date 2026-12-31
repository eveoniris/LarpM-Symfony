<?php

declare(strict_types=1);

namespace App\Controller\Personnage;

use App\Controller\AbstractPersonnageController;
use App\Entity\Personnage;
use App\Entity\PersonnagesReligions;
use App\Entity\Priere;
use App\Entity\Religion;
use App\Entity\User;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Enum\TriggerType;
use App\Form\Personnage\PersonnageReligionType;
use App\Repository\PriereRepository;
use App\Repository\ReligionLevelRepository;
use App\Security\MultiRolesExpression;
use App\Security\Voter\PersonnageVoter;
use App\Service\PagerService;
use App\Service\PersonnageReligionNiveauService;
use App\Service\PersonnageService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Religion d'un personnage : religions, prières, descriptions.
 */
#[Route('/personnage', name: 'personnage.')]
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
final class PersonnageReligionController extends AbstractPersonnageController
{
    /**
     * Ajoute une religion à un personnage.
     */
    #[Route('/{personnage}/addReligion', name: 'religion.add')]
    public function addReligionAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        PersonnageService $personnageService,
        ReligionLevelRepository $religionLevelRepository,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage, [Role::SCENARISTE, Role::ORGA]);

        // refuser la demande si le personnage est Fanatique
        if ($personnage->isFanatique()) {
            $this->addFlash('error', 'Désolé, vous êtes un Fanatique, il vous est impossible de choisir une nouvelle religion. Veuillez contacter votre orga en cas de problème.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId(), 'tab' => 'religions'], 303);
        }

        // Vérifier si on peut encore effectuer des modifications
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        // Un prêtre sans religion Fervent ni Fanatique ne peut choisir qu'à l'un de ces deux niveaux (sinon pas de prières)
        $pretreSansReligionFervente = $personnage->isPretreSansReligionFervente();

        $personnageReligion = new PersonnagesReligions();
        $personnageReligion->setPersonnage($personnage);

        // ne proposer que les religions que le personnage ne pratique pas déjà ...
        $availableReligions = $personnageService->getAvailableReligions($personnage, $this->can(self::IS_ADMIN));

        if (0 === $availableReligions->count()) {
            $this->addFlash(
                'error',
                'Désolé, il n\'y a plus de religion disponibles (Sérieusement ? vous êtes éclectique, c\'est bien, mais ... faudrait savoir ce que vous voulez non ? L\'heure n\'est-il pas venu de faire un choix parmi tous ces dieux ?)',
            );

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $form = $this->createForm(PersonnageReligionType::class, $personnageReligion, [
            'niveau_minimum' => $pretreSansReligionFervente ? 2 : 1,
        ])->add('religion', ChoiceType::class, [
            'required' => true,
            'label' => 'Votre religion',
            'choices' => $availableReligions,
            'choice_label' => 'label',
            'choice_attr' => static fn (Religion $religion): array => ['data-label' => $religion->getLabel()],
            'placeholder' => '— Choisir une religion —',
            'attr' => ['data-confirm-choice-target' => 'select', 'data-confirm-choice-name' => 'religion'],
            'constraints' => [new NotBlank(message: 'Veuillez choisir une religion.')],
        ])->add('save', SubmitType::class, [
            'label' => 'Valider votre religion',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var PersonnagesReligions $personnageReligion */
            $personnageReligion = $form->getData();

            // supprimer toutes les autres religions si l'utilisateur a choisi Sans
            if ($personnageReligion->getReligion()?->isSans()) {
                // Un prêtre ne peu pas prendre "Sans"; S'il a "Sans" il ne peut pas prendre de ferveur
                if ($personnage->isPriest()) {
                    $this->addFlash('error', "Par Chrom! Un prêtre sans religion ?! C'est non !");

                    return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
                }

                $personnagesReligions = $personnage->getPersonnagesReligions();
                $verrouKept = false;
                foreach ($personnagesReligions as $oldReligion) {
                    if ($oldReligion->isVerrouille() && !$this->isGranted(Role::ADMIN->value)) {
                        $verrouKept = true;
                        continue;
                    }
                    $this->entityManager->remove($oldReligion);
                    $personnage->removePersonnagesReligions($oldReligion);
                }
                if ($verrouKept) {
                    $this->addFlash('warning', 'Une religion verrouillée a été conservée malgré le choix « Sans religion ».');
                }

                // pas plus de Pratiquant
                if (1 < $personnageReligion->getReligionLevel()?->getIndex()) {
                    $this->addFlash('error', "Être sans religion ne permet pas d'être plus que pratiquant");
                }
                $religionLevel = $religionLevelRepository->findOneBy(['index' => 1]);
                $personnageReligion->setReligionLevel($religionLevel);
            } else {
                if ($pretreSansReligionFervente && 2 > ($personnageReligion->getReligionLevel()?->getIndex() ?? 0)) {
                    $this->addFlash('error', 'Un prêtre doit choisir sa religion au niveau Fervent ou Fanatique pour recevoir ses prières.');

                    return $this->redirectToRoute('personnage.religion.add', ['personnage' => $personnage->getId()], 303);
                }

                // supprimer toutes les autres religions si l'utilisateur à choisi fanatique
                if (3 === $personnageReligion->getReligionLevel()?->getIndex()) {
                    $personnagesReligions = $personnage->getPersonnagesReligions();
                    $verrouKept = false;
                    foreach ($personnagesReligions as $oldReligion) {
                        if ($oldReligion->isVerrouille() && !$this->isGranted(Role::ADMIN->value)) {
                            $verrouKept = true;
                            continue;
                        }
                        $this->entityManager->remove($oldReligion);
                        $personnage->removePersonnagesReligions($oldReligion);
                    }
                    if ($verrouKept) {
                        $this->addFlash('warning', 'Une religion verrouillée a été conservée malgré le passage Fanatique.');
                    }
                }

                // n'autoriser qu'un Fervent que si l'utilisateur n'a pas encore Fervent.
                if (2 === $personnageReligion->getReligionLevel()?->getIndex() && $personnage->isFervent()) {
                    $this->addFlash(
                        'error',
                        'Désolé, vous êtes déjà Fervent d\'une autre religion, il vous est impossible de choisir une nouvelle religion en tant que Fervent. Veuillez contacter votre orga en cas de problème.',
                    );

                    return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
                }
            }

            $this->log($personnageReligion, LogActionType::ADD_RELIGION);

            // garder la collection en mémoire à jour : le rattrapage des prières lit la religion principale
            $personnage->addPersonnagesReligions($personnageReligion);
            $this->entityManager->persist($personnageReligion);
            $this->entityManager->flush();

            // Si la religion est au niveau fervent (2) ou fanatique (3), donner les prières
            // manquantes au cas où la prêtrise avait été obtenue via la classe sans religion.
            if (($personnageReligion->getReligionLevel()?->getIndex() ?? 0) >= 2) {
                $personnageService->giveMissingPretrisePreieres($personnage);
                $this->entityManager->flush();
            }

            $this->addFlash('success', 'Le personnage a été sauvegardé.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/religion_add.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'religions' => $availableReligions,
            'pretreSansReligionFervente' => $pretreSansReligionFervente,
        ]);
    }

    /**
     * Page où le joueur modifie d'un palier le niveau d'une de ses religions (règle REL-03).
     */
    #[Route('/{personnage}/religion/niveau', name: 'religion.niveau')]
    public function religionNiveauAction(
        #[MapEntity]
        Personnage $personnage,
        PersonnageReligionNiveauService $niveauService,
    ): RedirectResponse|Response {
        $this->denyUnlessJoueur($personnage);

        $refus = [];
        foreach ($personnage->getPersonnagesReligions() as $lien) {
            $refus[$lien->getId()] = [
                1 => $niveauService->refus($personnage, $lien, 1),
                -1 => $niveauService->refus($personnage, $lien, -1),
            ];
        }

        return $this->render('personnage/religion_niveau.twig', [
            'personnage' => $personnage,
            'refus' => $refus,
            'dejaModifie' => $niveauService->aDejaModifie($personnage),
            'verrouille' => $personnage->isModificationVerrouillee(),
        ]);
    }

    /**
     * Monte ou descend d'un palier le niveau d'une religion du personnage (règle REL-03, journalisé).
     */
    #[Route('/{personnage}/religion/{personnageReligion}/niveau/{sens}', name: 'religion.niveau.modifier', requirements: ['sens' => 'monter|descendre'], methods: ['POST'])]
    public function religionNiveauModifierAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnagesReligions $personnageReligion,
        string $sens,
        PersonnageReligionNiveauService $niveauService,
    ): RedirectResponse {
        $this->denyUnlessJoueur($personnage);

        $retour = $this->redirectToRoute('personnage.religion.niveau', ['personnage' => $personnage->getId()], 303);

        if (!$this->isCsrfTokenValid('religion_niveau_' . $personnageReligion->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide, veuillez réessayer.');

            return $retour;
        }

        if ($personnage->isModificationVerrouillee()) {
            $this->addFlash('error', "Désolé, il n'est plus possible de modifier ce personnage.");

            return $retour;
        }

        $pas = 'monter' === $sens ? 1 : -1;
        $raison = $niveauService->refus($personnage, $personnageReligion, $pas);
        if (null !== $raison) {
            $this->addFlash('error', $raison);

            return $retour;
        }

        $user = $this->getUser();
        try {
            $niveauService->appliquer($personnage, $personnageReligion, $pas, $user instanceof User ? $user : null);
        } catch (\InvalidArgumentException $e) {
            // requête simultanée : la modification de la période vient d'être prise par une autre requête
            $this->addFlash('error', $e->getMessage());

            return $retour;
        }
        $this->addFlash('success', 'Le niveau de votre religion a été modifié.');

        return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'religions'], 303);
    }

    /** Réservé au joueur (interprète) du personnage, sans exception pour le staff. */
    private function denyUnlessJoueur(Personnage $personnage): void
    {
        if (!$this->isGranted(PersonnageVoter::JOUEUR, $personnage)) {
            throw $this->createAccessDeniedException();
        }
    }

    /**
     * Ajoute une priere à un personnage.
     */
    #[Route('/{personnage}/priere/{priere}/add', name: 'add.priere')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminAddPriereAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Priere $priere,
    ): RedirectResponse {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $priere->addPersonnage($personnage);

        $this->entityManager->flush();

        $this->addFlash('success', $priere->getLabel() . ' a été ajoutée.');

        return (
            $this->redirectToReferer($request) ?? $this->redirectToRoute('personnage.update.priere', [
                'personnage' => $personnage->getId(),
                303,
            ])
        );
    }

    /**
     * Affiche la liste des prières pour modifications.
     */
    #[Route('/{personnage}/priere/update', name: 'update.priere')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdatePriereAction(
        Request $request,
        PagerService $pagerService,
        #[MapEntity]
        Personnage $personnage,
        PriereRepository $priereRepository,
    ): Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $pagerService->setRequest($request)->setRepository($priereRepository)->setLimit(50);

        return $this->render('personnage/updatePriere.twig', [
            'personnage' => $personnage,
            'pagerService' => $pagerService,
            'paginator' => $priereRepository->searchPaginated($pagerService),
        ]);
    }

    /**
     * Retire une priere à un personnage.
     */
    #[Route('/{personnage}/priere/{priere}/delete', name: 'priere.delete')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminRemovePriereAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Priere $priere,
    ): RedirectResponse {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $priere->removePersonnage($personnage);

        $this->entityManager->flush();

        $this->addFlash('success', $priere->getLabel() . ' a été retirée.');

        return $this->redirectToReferer($request) ?? $this->redirectToRoute('personnage.update.priere', ['personnage' => $personnage->getId()], 303);
    }

    #[Route('/{personnage}/priere/{priere}/detail', name: 'priere.detail')]
    public function priereDetailAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Priere $priere,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage);

        if (!$personnage->isKnownPriere($priere)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette prière !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('priere/detail.twig', [
            'priere' => $priere,
            'personnage' => $personnage,
            'filename' => $priere->getPrintLabel(),
        ]);
    }

    /**
     * Obtenir le document lié à une priere.
     */
    #[Route('/{personnage}/priere/{priere}/document', name: 'priere.document')]
    #[IsGranted(Role::USER->value)]
    public function priereDocumentAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Priere $priere,
    ): BinaryFileResponse|RedirectResponse {
        $this->hasAccess($personnage);

        if (!$personnage->isKnownPriere($priere)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette prière !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->sendDocument($priere);
    }

    /**
     * Retire une religion d'un personnage.
     */
    #[Route('/{personnage}/religion/{personnageReligion}/delete', name: 'delete.religion')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminRemoveReligionAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnagesReligions $personnageReligion,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        // Une religion verrouillée ne peut être retirée que par un admin.
        if ($personnageReligion->isVerrouille() && !$this->isGranted(Role::ADMIN->value)) {
            $this->addFlash('error', 'Cette religion est verrouillée : seul un administrateur peut la retirer.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'religions'], 303);
        }

        return $this->genericDelete(
            $personnageReligion,
            'Supprimer une religion',
            'La religion a été supprimée',
            $this->generateUrl('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'religions']),
            [
                // it's an admin view, do not need to test role for this breadcrumb
                ['route' => $this->generateUrl('personnage.list'), 'name' => 'Liste des personnages'],
                [
                    'route' => $this->generateUrl('personnage.detail.tab', [
                        'personnage' => $personnage->getId(),
                        'tab' => 'religions',
                    ]),
                    'name' => $personnage->getPublicName(),
                ],
                ['name' => 'Supprimer une religion'],
            ],
        );
    }

    /**
     * Verrouille / déverrouille une religion d'un personnage (admin uniquement).
     *
     * Une religion verrouillée est protégée contre le retrait manuel et contre l'effacement
     * automatique déclenché par le choix « Sans religion » ou le passage Fanatique.
     */
    #[Route('/{personnage}/religion/{personnageReligion}/lock', name: 'lock.religion')]
    #[IsGranted('ROLE_ADMIN')]
    public function toggleReligionLockAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnagesReligions $personnageReligion,
    ): RedirectResponse {
        $personnageReligion->setVerrouille(!$personnageReligion->isVerrouille());
        $this->log($personnageReligion, LogActionType::LOCK_RELIGION);
        $this->entityManager->flush();

        $this->addFlash('success', $personnageReligion->isVerrouille() ? 'Religion verrouillée.' : 'Religion déverrouillée.');

        return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'religions'], 303);
    }

    #[Route('/{personnage}/religion/description', name: 'religion.description')]
    public function religionDescriptionAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage, [Role::ORGA, Role::ADMIN]);

        if (!$personnage->hasTrigger(TriggerType::PRETRISE_INITIE)) {
            $this->addFlash('error', 'Désolé, vous ne pouvez pas choisir de descriptif de religion supplémentaire.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $availableDescriptionReligion = $this->personnageService->getAvailableDescriptionReligion($personnage);

        $form = $this
            ->createFormBuilder()
            ->add('religion', ChoiceType::class, [
                'required' => true,
                'label' => 'Choisissez votre nouveau descriptif religion',
                'multiple' => false,
                'expanded' => true,
                'choices' => $availableDescriptionReligion,
                'choice_label' => 'label',
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Valider',
                'attr' => [
                    'class' => 'btn btn-secondary',
                ],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            /** @var Religion $religion */
            $religion = $data['religion'];

            $personnage->addReligion($religion);

            if ($trigger = $personnage->getTrigger(TriggerType::PRETRISE_INITIE)) {
                $trigger->consume((string) $religion, choixId: $religion->getId());
            }
            $this->entityManager->flush();

            $this->addFlash('success', 'Vos modifications ont été enregistrées.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'competences'], 303);
        }

        return $this->render('personnage/descriptionReligion.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    #[Route('/{personnage}/religion/{religion}/stl', name: 'personnage.religion.stl')]
    #[IsGranted(Role::USER->value)]
    public function religionStlAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Religion $religion,
    ): BinaryFileResponse|RedirectResponse {
        $this->hasAccess($personnage, [Role::SCENARISTE, Role::ORGA, Role::REGLE]);

        if (!$personnage->isKnownReligion($religion)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette prière !');

            return $this->redirectToRoute('homepage', [], 303);
        }

        return $this->sendDocument(null, $religion->getStl());
    }
}
