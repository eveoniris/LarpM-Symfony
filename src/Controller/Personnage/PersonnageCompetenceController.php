<?php

declare(strict_types=1);

namespace App\Controller\Personnage;

use App\Controller\AbstractPersonnageController;
use App\Entity\Competence;
use App\Entity\ExperienceUsage;
use App\Entity\Gn;
use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Entity\PersonnageApprentissage;
use App\Enum\Role;
use App\Repository\GnRepository;
use App\Repository\PersonnageApprentissageRepository;
use App\Security\MultiRolesExpression;
use App\Service\PersonnageService;
use App\Service\RetraitCompetenceService;
use DateTime;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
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
        $availableCompetences = $personnageService->getAvailableCompetences($personnage, $this->hasRoles([Role::SCENARISTE, Role::ORGA]));
        if (0 === $availableCompetences->count()) {
            $this->addFlash('error', 'Désolé, il n\'y a plus de compétence disponible.');

            return $this->redirectToRoute('homepage', [], 303);
        }

        // construit le tableau de choix et les données utilisées par la modale de confirmation
        $choices = [];
        $choiceAttrs = [];
        foreach ($availableCompetences as $competence) {
            $cout = $personnageService->getCompetenceCout($personnage, $competence);
            $choices[$competence->getLabel() . ' (cout : ' . $cout . ' xp)'] = $competence->getId();
            $choiceAttrs[(int) $competence->getId()] = [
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

            if (null !== $service && !$service->hasErrors()) {
                $this->addFlash('success', 'Votre personnage a été sauvegardé.');

                return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'competences'], 303);
            }

            if (null !== $service) {
                $form->get('id')->addError(new FormError($service->getErrorsAsString()));
            }
        }

        return $this->render('personnage/competence.twig', [
            'form' => $form->createView(),
            'isAdmin' => $this->hasRoles([Role::ADMIN, Role::SCENARISTE]),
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
        RetraitCompetenceService $retraitCompetenceService,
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

        $usage = $personnage->getUsageARembourser($lastCompetence);
        // Identifie l'acquisition affichée : un second envoi ne doit pas retirer la précédente
        $acquisition = $lastCompetence->getId() . '-' . $usage?->getId();
        $choix = $retraitCompetenceService->choix($personnage, $lastCompetence);
        $gnJoue = $retraitCompetenceService->gnJoueDepuis($personnage, $lastCompetence);

        $builder = $this->createFormBuilder()->add('usage', HiddenType::class, ['data' => $acquisition]);
        if ([] !== $choix) {
            $builder->add('choix', ChoiceType::class, [
                'label' => 'Choix à retirer avec la compétence',
                'choices' => array_keys($choix),
                'choice_label' => static fn (int $id): string => $choix[$id],
                'choice_translation_domain' => false,
                'data' => array_keys($choix),
                'expanded' => true,
                'multiple' => true,
                'required' => false,
            ]);
        }

        if (null !== $gnJoue) {
            $builder->add('confirmation', CheckboxType::class, [
                'label' => 'Je confirme le retrait d\'une compétence qui a pu être jouée en jeu.',
                'attr' => ['data-confirm-choice-target' => 'accept'],
                'required' => false,
            ]);
        }

        $form = $builder
            ->add('save', SubmitType::class, [
                'label' => 'Retirer la compétence',
                'attr' => [
                    'class' => 'btn btn-secondary',
                ],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->get('usage')->getData() !== $acquisition) {
            $this->addFlash('error', 'La dernière compétence acquise a changé : vérifiez avant de confirmer.');

            return $this->redirectToRoute('personnage.delete.competence', ['personnage' => $personnage->getId()], 303);
        }

        if ($form->isSubmitted() && null !== $gnJoue && true !== $form->get('confirmation')->getData()) {
            $form->get('confirmation')->addError(new FormError('Confirmez le retrait pour continuer.'));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var list<int> $coches */
            $coches = [] !== $choix ? $form->get('choix')->getData() : [];

            // Choix et compétence partent ensemble, ou pas du tout.
            $rembourse = $this->entityManager->wrapInTransaction(static function () use ($retraitCompetenceService, $personnageService, $personnage, $lastCompetence, $coches): int {
                $retraitCompetenceService->retirerChoix($personnage, $lastCompetence, $coches);

                return $personnageService->removeCompetence($personnage, $lastCompetence);
            });

            $this->addFlash('success', 'La compétence a été retirée' . ($rembourse > 0 ? \sprintf(' et %d XP remboursée(s).', $rembourse) : ', aucune XP remboursée (compétence offerte).'));

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'competences'], 303);
        }

        return $this->render('personnage/removeCompetence.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'competence' => $lastCompetence,
            'xpRendue' => $usage?->getXpUse() ?? 0,
            'apprentissageRestaure' =>
                null !== $usage && $personnage->getApprentissages()->exists(static fn (int $i, PersonnageApprentissage $apprentissage): bool => $apprentissage->getExperienceUsage() === $usage),
            'choixNonRetrouvables' => $retraitCompetenceService->choixNonRetrouvables($personnage, $lastCompetence),
            'declencheursConserves' => $retraitCompetenceService->gnDesDeclencheursConserves($personnage, $lastCompetence),
            'gnJoue' => $gnJoue,
        ]);
    }

    /**
     * Retrait par un administrateur de n'importe quelle compétence : la ligne d'historique est rayée ou purgée.
     */
    #[Route('/{personnage}/competence/{competence}/retrait', name: 'retrait.competence', requirements: ['personnage' => Requirement::DIGITS, 'competence' => Requirement::DIGITS])]
    #[IsGranted(Role::ADMIN->value)]
    public function retraitAdminAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Competence $competence,
        PersonnageService $personnageService,
        RetraitCompetenceService $retraitCompetenceService,
    ): RedirectResponse|Response {
        $detenue = $personnage->getCompetences()->contains($competence);

        // L'usage cliqué doit être celui de ce personnage et de cette compétence.
        if ($request->query->has('usage')) {
            $id = $request->query->getInt('usage');
            $usage = $personnage
                ->getExperienceUsages()
                ->findFirst(static fn (int $i, ExperienceUsage $ligne): bool => $ligne->getId() === $id && $ligne->getCompetence()?->getId() === $competence->getId());
            if (null === $usage) {
                throw $this->createNotFoundException();
            }
        } else {
            $usage = $personnage->getUsageARembourser($competence);
            if (null === $usage && !$detenue) {
                throw $this->createNotFoundException();
            }
        }

        $actifs = $personnage->getAchatsActifs($competence);
        $etat = match (true) {
            null === $usage => 'sans',
            \in_array($usage, $actifs, true) => 'actif',
            null !== $usage->getDeletedAt() => 'raye',
            default => 'ancien',
        };
        $retour = ['personnage' => $personnage->getId(), 'tab' => 'competences'];
        $ici = ['personnage' => $personnage->getId(), 'competence' => $competence->getId()] + (null !== $usage ? ['usage' => $usage->getId()] : []);

        $gains = [];
        if ('ancien' === $etat && null !== $usage) {
            foreach ($retraitCompetenceService->gainsPurgeables($personnage, $competence, $usage) as $gain) {
                $gains[(int) $gain->getId()] = $gain;
            }
        }

        // Des effets ne sont à traiter que pour un achat encore actif, ou une compétence sans historique.
        $effets = 'sans' === $etat || 'actif' === $etat;
        // La compétence ne part que s'il ne reste aucun autre achat actif.
        $retiree = $effets && $detenue && \count($actifs) <= 1;
        $choix = $effets ? $retraitCompetenceService->choix($personnage, $competence, $usage) : [];
        $gnJoue = 'actif' === $etat ? $retraitCompetenceService->gnJoueDepuis($personnage, $competence, null, $usage) : null;
        $blocage = 'ancien' === $etat && [] === $gains;

        // Identifie la ligne et l'état affichés : un second envoi ne doit rien refaire.
        $acquisition = $competence->getId() . '-' . $usage?->getId() . '-' . $etat;
        $builder = $this->createFormBuilder()->add('usage', HiddenType::class, ['data' => $acquisition]);

        if (null !== $usage) {
            $modes = 'actif' === $etat ? ['Rayer la ligne (l\'historique la conserve)' => 'rayer'] : [];
            $modes['Purger la ligne (erreur à effacer de la fiche)'] = 'purger';
            $builder->add('mode', ChoiceType::class, [
                'label' => 'Ligne d\'historique',
                'choices' => $modes,
                'expanded' => true,
                'placeholder' => false,
                'constraints' => [new NotBlank(message: 'Choisissez de rayer ou de purger la ligne.')],
            ]);
        }

        if ([] !== $gains) {
            $builder->add('gain', ChoiceType::class, [
                'label' => 'Gain compensatoire à purger avec la ligne',
                'choices' => array_keys($gains),
                'choice_label' => static fn (int $id): string => \sprintf(
                    '%s : %s (%d XP)',
                    $gains[$id]->getOperationDate()->format('d/m/Y H:i'),
                    $gains[$id]->getExplanation(),
                    $gains[$id]->getXpGain(),
                ),
                'choice_translation_domain' => false,
                'data' => array_key_first($gains),
                'expanded' => true,
            ]);
        }

        if ([] !== $choix) {
            $builder->add('choix', ChoiceType::class, [
                'label' => 'Choix à retirer avec la compétence',
                'choices' => array_keys($choix),
                'choice_label' => static fn (int $id): string => $choix[$id],
                'choice_translation_domain' => false,
                'data' => array_keys($choix),
                'expanded' => true,
                'multiple' => true,
                'required' => false,
            ]);
        }

        if (null !== $gnJoue) {
            $builder->add('confirmation', CheckboxType::class, [
                'label' => 'Je confirme le retrait d\'une compétence qui a pu être jouée en jeu.',
                'attr' => ['data-confirm-choice-target' => 'accept'],
                'required' => false,
            ]);
        }

        $form = $builder
            ->add('save', SubmitType::class, [
                'label' => match (true) {
                    $retiree => 'Retirer la compétence',
                    $effets => 'Rembourser cet achat',
                    default => 'Purger la ligne',
                },
                'attr' => [
                    'class' => 'btn btn-secondary',
                ],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->get('usage')->getData() !== $acquisition) {
            $this->addFlash('error', 'L\'historique a changé : vérifiez avant de confirmer.');

            return $this->redirectToRoute('personnage.retrait.competence', $ici, 303);
        }

        if ($form->isSubmitted() && null !== $gnJoue && true !== $form->get('confirmation')->getData()) {
            $form->get('confirmation')->addError(new FormError('Confirmez le retrait pour continuer.'));
        }

        if (!$blocage && $form->isSubmitted() && $form->isValid()) {
            $purge = null !== $usage && 'purger' === $form->get('mode')->getData();
            $gain = [] !== $gains ? $gains[$form->get('gain')->getData()] : null;
            /** @var list<int> $coches */
            $coches = [] !== $choix ? $form->get('choix')->getData() : [];
            // Hors du dernier achat (ou sans historique), les choix sans lien vers un achat ne sont pas devinés.
            $horsOrdre = null === $usage || $personnage->getDernierUsageActif() !== $usage;

            $rendu = $this->entityManager->wrapInTransaction(static function () use (
                $retraitCompetenceService,
                $personnageService,
                $personnage,
                $competence,
                $usage,
                $effets,
                $purge,
                $gain,
                $horsOrdre,
                $coches,
            ): int {
                $rendu = 0;
                if ($effets) {
                    $retraitCompetenceService->retirerChoix($personnage, $competence, $coches, $usage);
                    $rendu = $personnageService->removeCompetence($personnage, $competence, false, $usage, $horsOrdre);
                }

                // Après les effets : la suppression de la ligne efface les liens qui les désignent.
                if ($purge) {
                    $retraitCompetenceService->purger($personnage, $usage, $gain);
                }

                return $rendu;
            });

            $this->addFlash('success', \sprintf(
                '%s%s',
                match (true) {
                    $retiree => 'La compétence a été retirée, ' . $rendu . ' XP rendue(s).',
                    $effets => 'Achat remboursé, ' . $rendu . ' XP rendue(s). La compétence reste inchangée.',
                    default => 'Aucune XP rendue.',
                },
                $purge ? ' La ligne d\'historique a été purgée.' : '',
            ));

            return $this->redirectToRoute('personnage.detail.tab', $retour, 303);
        }

        $famille = $competence->getCompetenceFamily();
        $index = $competence->getLevel()?->getIndex() ?? 0;

        return $this->render('personnage/retraitCompetence.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'competence' => $competence,
            'etat' => $etat,
            'effets' => $effets,
            'retiree' => $retiree,
            'blocage' => $blocage,
            'xpRendue' => 'actif' === $etat && null !== $usage ? $usage->getXpUse() : 0,
            'apprentissageRestaure' =>
                'actif' === $etat && $personnage->getApprentissages()->exists(static fn (int $i, PersonnageApprentissage $apprentissage): bool => $apprentissage->getExperienceUsage() === $usage),
            'choixNonRetrouvables' => $effets && $retraitCompetenceService->choixNonRetrouvables($personnage, $competence, $usage),
            'declencheursConserves' => $effets ? $retraitCompetenceService->gnDesDeclencheursConserves($personnage, $competence, $usage) : [],
            'horsOrdre' => $effets && (null === $usage || $personnage->getDernierUsageActif() !== $usage),
            // Retirer un niveau inférieur laisse un saut dans la famille.
            'niveauxSuperieurs' => !$retiree
                ? []
                : $personnage
                    ->getCompetences()
                    ->filter(static fn (Competence $autre): bool => $autre->getCompetenceFamily() === $famille && ($autre->getLevel()?->getIndex() ?? 0) > $index)
                    ->getValues(),
            'gnJoue' => $gnJoue,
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
        GnRepository $gnRepository,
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
