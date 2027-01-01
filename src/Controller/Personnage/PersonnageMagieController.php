<?php

declare(strict_types=1);

namespace App\Controller\Personnage;

use App\Controller\AbstractPersonnageController;
use App\Entity\Domaine;
use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Entity\Potion;
use App\Entity\Sort;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Enum\TriggerType;
use App\Form\PersonnageUpdateDomaineType;
use App\Repository\DomaineRepository;
use App\Repository\PotionRepository;
use App\Repository\SortRepository;
use App\Security\MultiRolesExpression;
use App\Service\CarteAlchimisteService;
use App\Service\PagerService;
use App\Service\PersonnageService;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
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
 * Magie d'un personnage : sorts, potions, domaines, carte d'alchimie.
 */
#[Route('/personnage', name: 'personnage.')]
final class PersonnageMagieController extends AbstractPersonnageController
{
    /**
     * Ajoute une potion à un personnage.
     */
    #[Route('/{personnage}/addPotion', name: 'add.potion')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    // TODO check
    public function adminAddPotionAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        PotionRepository $potionRepository,
    ): RedirectResponse {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $potionID = $request->query->get('potion');

        $potion = $potionRepository->find($potionID);

        if (null === $potion) {
            throw $this->createNotFoundException('Potion introuvable.');
        }

        $nomPotion = $potion->getLabel();

        if ($personnage->isKnownPotion($potion)) {
            $this->addFlash('warning', $nomPotion . ' est déjà connue par ce personnage.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $personnage->addPotion($potion);

        $this->log([
            'personnage_id' => $personnage->getId(),
            'potion_id' => $potion->getId(),
        ], LogActionType::ADD_POTION);

        $this->entityManager->flush();

        $this->addFlash('success', $nomPotion . ' a été ajoutée.');

        return $this->redirectToRoute('personnage.update.potion', ['personnage' => $personnage->getId(), 303]);
    }

    /**
     * Ajoute un sort à un personnage.
     */
    #[Route('/{personnage}/sort/{sort}/add', name: 'add.sort')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminAddSortAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Sort $sort,
    ): RedirectResponse {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $personnage->addSort($sort);

        $this->log(['personnage_id' => $personnage->getId(), 'sort_id' => $sort->getId()], LogActionType::ADD_SORT);

        $this->entityManager->flush();

        $this->addFlash('success', $sort->getLabel() . ' ' . $sort->getNiveau() . ' a été ajouté.');

        return (
            $this->redirectToReferer($request) ?? $this->redirectToRoute('personnage.update.sort', [
                'personnage' => $personnage->getId(),
                303,
            ])
        );
    }

    /**
     * Choix d'une nouvelle potion.
     */
    #[Route('/{personnage}/potion/{niveau}/add', name: 'potion')]
    #[IsGranted(Role::USER->value)]
    public function potionAddAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        PotionRepository $potionRepository,
        int $niveau,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage, [Role::ORGA, Role::ADMIN]);

        $niveaux = [
            1 => TriggerType::ALCHIMIE_APPRENTI,
            2 => TriggerType::ALCHIMIE_INITIE,
            3 => TriggerType::ALCHIMIE_EXPERT,
            4 => TriggerType::ALCHIMIE_MAITRE,
        ];
        foreach ($niveaux as $i => $tag) {
            if (!($niveau === $i && !$personnage->hasTrigger($tag))) {
                continue;
            }

            $this->addFlash('error', 'Désolé, vous ne pouvez pas choisir de potions supplémentaires.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $potions = $potionRepository->findByNiveau($niveau);

        // Keep only the new one
        foreach ($potions as $k => $potion) {
            if (!$personnage->isKnownPotion($potion)) {
                continue;
            }

            unset($potions[$k]);
        }

        $form = $this->createFormBuilder()->add('potion', ChoiceType::class, [
            'required' => true,
            'label' => 'Choisissez votre potion',
            'multiple' => false,
            // 'autocomplete' => true,
            'expanded' => true,
            'choices' => $potions,
            'choice_label' => 'fullLabel',
        ])->add('save', SubmitType::class, ['label' => 'Valider votre potion'])->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $potion = $form->getData()['potion'] ?? null;

            if (!$potion) {
                $this->addFlash('danger', 'Veuillez sélectionner une potion.');

                return $this->redirectToRoute('personnage.potion', ['niveau' => $niveau, 'personnage' => $personnage->getId()], 303);
            }

            if ($personnage->isKnownPotion($potion)) {
                $this->addFlash('danger', 'Vous connaissez déjà cette potion.');

                return $this->redirectToRoute('personnage.potion', ['niveau' => $niveau, 'personnage' => $personnage->getId()], 303);
            }

            // Ajout de la potion au personnage
            $personnage->addPotion($potion);
            $this->entityManager->persist($personnage);

            // suppression du trigger
            switch ($niveau) {
                case 1:
                    $trigger = $personnage->getTrigger(TriggerType::ALCHIMIE_APPRENTI);
                    // May not come from trigger
                    if ($trigger) {
                        $trigger->consume(potion: $potion);
                    }
                    break;
                case 2:
                    $trigger = $personnage->getTrigger(TriggerType::ALCHIMIE_INITIE);
                    // May not come from trigger
                    if ($trigger) {
                        $trigger->consume(potion: $potion);
                    }
                    break;
                case 3:
                    $trigger = $personnage->getTrigger(TriggerType::ALCHIMIE_EXPERT);
                    // May not come from trigger
                    if ($trigger) {
                        $trigger->consume(potion: $potion);
                    }
                    break;
                case 4:
                    // May not come from trigger
                    $trigger = $personnage->getTrigger(TriggerType::ALCHIMIE_MAITRE);
                    if ($trigger) {
                        $trigger->consume(potion: $potion);
                    }
                    break;
            }

            $logAction = new LogAction();
            $logAction->setDate(new DateTime());
            $logAction->setUser($this->getUser());
            $logAction->setType(LogActionType::ADD_POTION);
            $logAction->setData([
                'personnage_id' => $personnage->getId(),
                'potion' => $potion->getId(),
            ]);
            $this->entityManager->persist($logAction);

            $this->entityManager->flush();

            $this->addFlash('success', 'Vos modifications ont été enregistrées.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/potion.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'potions' => $potions,
            'niveau' => $niveau,
        ]);
    }

    /**
     * Choix d'un domaine de magie.
     */
    #[Route('/{personnage}/domaineMagie', name: 'domaine')]
    public function domaineMagieAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        PersonnageService $personnageService,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage, [Role::ORGA, Role::ADMIN]);

        // Le domaine de niveau 1 utilise le trigger DOMAINE_MAGIE, le domaine supplémentaire Expert utilise MAGIE_EXPERT
        if (!$personnage->hasTrigger(TriggerType::DOMAINE_MAGIE) && !$personnage->hasTrigger(TriggerType::MAGIE_EXPERT)) {
            $this->addFlash('error', 'Désolé, vous ne pouvez pas choisir de domaine de magie supplémentaire.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $availableDomaines = $personnageService->getAvailableDomaines($personnage);

        $form = $this->createFormBuilder()->add('domaine', ChoiceType::class, [
            'required' => true,
            'label' => 'Choisissez votre domaine de magie',
            'multiple' => false,
            'expanded' => true,
            'choices' => $availableDomaines,
            'choice_label' => 'label',
        ])->add('save', SubmitType::class, ['label' => 'Valider votre domaine de magie'])->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            /** @var Domaine $domaine */
            $domaine = $data['domaine'];

            // Ajout du domaine de magie au personnage
            $personnage->addDomaine($domaine);
            $this->entityManager->persist($personnage);

            // suppression du trigger consommé (DOMAINE_MAGIE niveau 1 ou MAGIE_EXPERT domaine supplémentaire)
            $trigger = $personnage->getTrigger(TriggerType::DOMAINE_MAGIE) ?? $personnage->getTrigger(TriggerType::MAGIE_EXPERT);
            if ($trigger) {
                $trigger->consume($domaine->getLabel(), choixId: $domaine->getId());
            }

            $logAction = new LogAction();
            $logAction->setDate(new DateTime());
            $logAction->setUser($this->getUser());
            $logAction->setType(LogActionType::ADD_SORT);
            $logAction->setData([
                'personnage_id' => $personnage->getId(),
                'domaine_id' => $domaine->getId(),
            ]);
            $this->entityManager->persist($logAction);

            $this->entityManager->flush();

            $this->addFlash('success', 'Vos modifications ont été enregistrées.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $sortsExemples = [];
        foreach ($availableDomaines as $domaine) {
            $sortsExemples[$domaine->getId()] = $personnageService->getSortsExemples($domaine, $personnage);
        }

        return $this->render('personnage/domaineMagie.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'domaines' => $availableDomaines,
            'sortsExemples' => $sortsExemples,
        ]);
    }

    /**
     * Choix d'un nouveau sortilège.
     */
    #[Route('/{personnage}/sort/{sort}', name: 'sort.choose', requirements: ['personnage' => Requirement::DIGITS])]
    public function chooseSortAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        int $sort,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage, [Role::ORGA, Role::ADMIN]);

        $niveau = $sort;

        // Le trigger du niveau demandé est requis, sinon un sort de niveau supérieur serait offert
        $sortTag =
            [
                1 => TriggerType::SORT_APPRENTI,
                2 => TriggerType::SORT_INITIE,
                3 => TriggerType::SORT_EXPERT,
                4 => TriggerType::SORT_MAITRE,
            ][$niveau] ?? null;

        if (null === $sortTag || !$personnage->hasTrigger($sortTag)) {
            $this->addFlash('error', 'Désolé, vous ne pouvez pas choisir de sorts supplémentaires.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $sorts = $this->personnageService->getAvailableSorts($personnage, $niveau);

        $form = $this->createFormBuilder()->add('sort', ChoiceType::class, [
            'required' => true,
            'label' => 'Choisissez votre sort',
            'multiple' => false,
            'expanded' => true,
            'autocomplete' => true,
            'choices' => $sorts,
            'choice_label' => 'fullLabel',
        ])->add('save', SubmitType::class, ['label' => 'Valider votre sort'])->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $sort = $data['sort'];

            // Ajout du domaine de magie au personnage
            $personnage->addSort($sort);
            $this->entityManager->persist($personnage);

            // suppression du trigger
            switch ($niveau) {
                case 1:
                    if ($trigger = $personnage->getTrigger(TriggerType::SORT_APPRENTI)) {
                        $trigger->consume(sort: $sort);
                    }
                    break;
                case 2:
                    if ($trigger = $personnage->getTrigger(TriggerType::SORT_INITIE)) {
                        $trigger->consume(sort: $sort);
                    }
                    break;
                case 3:
                    if ($trigger = $personnage->getTrigger(TriggerType::SORT_EXPERT)) {
                        $trigger->consume(sort: $sort);
                    }
                    break;
                case 4:
                    if ($trigger = $personnage->getTrigger(TriggerType::SORT_MAITRE)) {
                        $trigger->consume(sort: $sort);
                    }
                    break;
            }

            $logAction = new LogAction();
            $logAction->setDate(new DateTime());
            $logAction->setUser($this->getUser());
            $logAction->setType(LogActionType::ADD_SORT);
            $logAction->setData([
                'personnage_id' => $personnage->getId(),
                'niveau' => $niveau,
                'sort_id' => $sort->getId(),
            ]);
            $this->entityManager->persist($logAction);

            $this->entityManager->flush();

            $this->addFlash('success', 'Vos modifications ont été enregistrées.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/sort.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'sorts' => $sorts,
            'niveau' => $niveau,
        ]);
    }

    /**
     * Obtenir le document lié à un sort.
     */
    #[Route('/{personnage}/sort/{sort}/document', name: 'sort.document')]
    public function sortDocumentAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Sort $sort,
    ): BinaryFileResponse|RedirectResponse {
        $this->hasAccess($personnage, [Role::ORGA, Role::ADMIN]);

        if (!$personnage->isKnownSort($sort)) {
            $this->addFlash('error', 'Vous ne connaissez pas ce sort !');

            return $this->redirectToRoute('personnage.detail', ['personage' => $personnage->getId()], 303);
        }

        return $this->sendDocument($sort);
    }

    /**
     * Retire une potion à un personnage.
     */
    #[Route('/{personnage}/potion/{potion}/delete', name: 'delete.potion')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminRemovePotionAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Potion $potion,
    ): RedirectResponse {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $nomPotion = $potion->getLabel();
        $personnage->removePotion($potion);

        $this->log([
            'personnage_id' => $personnage->getId(),
            'potion_id' => $potion->getId(),
        ], LogActionType::REMOVE_POTION);

        $this->entityManager->flush();

        $this->addFlash('success', $nomPotion . ' a été retirée.');

        return (
            $this->redirectToReferer($request) ?? $this->redirectToRoute('personnage.update.potion', [
                'personnage' => $personnage->getId(),
                303,
            ])
        );
    }

    #[Route('/{personnage}/domaine/{domaine}/delete', name: 'delete.domaine')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminRemoveDomaineAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Domaine $domaine,
    ): RedirectResponse {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $nomDomaine = $domaine->getLabel();

        $personnage->removeDomaine($domaine);

        $this->entityManager->flush();

        $this->addFlash('success', $nomDomaine . ' a été retirée.');

        return (
            $this->redirectToReferer($request) ?? $this->redirectToRoute('personnage.update.domaine', [
                'personnage' => $personnage->getId(),
                303,
            ])
        );
    }

    /**
     * Retire un sort à un personnage.
     */
    #[Route('/{personnage}/sort/{sort}/delete', name: 'delete.sort')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminRemoveSortAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Sort $sort,
    ): RedirectResponse {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $personnage->removeSort($sort);

        $this->log(['personnage_id' => $personnage->getId(), 'sort_id' => $sort->getId()], LogActionType::REMVOVE_SORT);

        $this->entityManager->flush();

        $this->addFlash('success', $sort->getLabel() . ' ' . $sort->getNiveau() . ' a été retiré.');

        return (
            $this->redirectToReferer($request) ?? $this->redirectToRoute('personnage.update.sort', [
                'personnage' => $personnage->getId(),
                303,
            ])
        );
    }

    /**
     * Affiche la liste des potions pour modification.
     */
    #[Route('/{personnage}/updatePotion', name: 'update.potion')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdatePotionAction(
        Request $request,
        PagerService $pagerService,
        #[MapEntity]
        Personnage $personnage,
        PotionRepository $potionRepository,
    ): Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $pagerService->setRequest($request)->setRepository($potionRepository)->setLimit(50);

        return $this->render('personnage/updatePotion.twig', [
            'pagerService' => $pagerService,
            'paginator' => $potionRepository->searchPaginated($pagerService),

            'personnage' => $personnage,
        ]);
    }

    /**
     * Affiche la liste des sorts pour modification.
     */
    #[Route('/{personnage}/updateSort', name: 'update.sort')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateSortAction(
        Request $request,
        PagerService $pagerService,
        #[MapEntity]
        Personnage $personnage,
        SortRepository $sortRepository,
    ): Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $pagerService->setRequest($request)->setRepository($sortRepository)->setLimit(50);

        return $this->render('personnage/updateSort.twig', [
            'personnage' => $personnage,
            'pagerService' => $pagerService,
            'paginator' => $sortRepository->searchPaginated($pagerService),
        ]);
    }

    /**
     * Modifie la liste des domaines de magie.
     */
    #[Route('/{personnage}/updateDomaine', name: 'update.domaine')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateDomaineAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $originalDomaines = new ArrayCollection();
        foreach ($personnage->getDomaines() as $domaine) {
            $originalDomaines->add($domaine);
        }

        $form = $this->createForm(PersonnageUpdateDomaineType::class, $personnage)->add('save', SubmitType::class, [
            'label' => 'Valider les modifications',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $personnage = $form->getData();

            foreach ($personnage->getDomaines() as $domaine) {
                $domaine->addPersonnage($personnage);
            }

            foreach ($originalDomaines as $domaine) {
                if ($personnage->getDomaines()->contains($domaine)) {
                    continue;
                }

                $domaine->removePersonnage($personnage);
            }

            $this->entityManager->persist($personnage);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le personnage a été sauvegardé.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/update.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    /**
     * Carte alchimiste/herboriste individuelle (imprimable).
     */
    #[Route('/{personnage}/carte-alchimie', name: 'carte.alchimie')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function carteAlchimieAction(
        #[MapEntity]
        Personnage $personnage,
        CarteAlchimisteService $carteAlchimisteService,
    ): Response {
        if (!$carteAlchimisteService->hasCarteAlchimisteCompetence($personnage)) {
            $this->addFlash('error', 'Ce personnage n\'a pas la compétence Alchimie ou Herboristerie.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()]);
        }

        $participant = $personnage->getLastParticipant();
        $gnId = $participant?->getGn()?->getId() ?? 0;
        $userId = $personnage->getUser()?->getId() ?? 0;
        $ean = $carteAlchimisteService->generateEan((int) $gnId, (int) $userId, 1);

        return $this->render('personnage/carte_alchimie.twig', [
            'personnage' => $personnage,
            'participant' => $participant,
            'ean' => $ean,
            'barcode' => $carteAlchimisteService->generateBarcodeSvgLabel($ean),
            'competences' => $carteAlchimisteService->getCompetenceLabels($personnage),
        ]);
    }

    #[Route('/{personnage}/magie', name: 'magie')]
    public function magieAction(
        #[MapEntity]
        Personnage $personnage,
        DomaineRepository $domaineRepository,
        PersonnageService $personnageService,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage);

        $domaines = $domaineRepository->findAll();
        $sortsExemples = [];
        foreach ($domaines as $domaine) {
            $sortsExemples[$domaine->getId()] = $personnageService->getSortsExemples($domaine, $personnage);
        }

        return $this->render('personnage/magie.twig', [
            'domaines' => $domaines,
            'personnage' => $personnage,
            'sortsExemples' => $sortsExemples,
        ]);
    }

    /**
     * Detail d'un sort.
     */
    #[Route('/{personnage}/sort/{sort}/detail', name: 'sort.detail', requirements: [
        'personnage' => Requirement::DIGITS,
    ])]
    public function sortDetailAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Sort $sort,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage);

        if (!$personnage->isKnownSort($sort)) {
            $this->addFlash('error', 'Vous ne connaissez pas ce sort !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('sort/detail.twig', [
            'sort' => $sort,
            'personnage' => $personnage,
            'filename' => $sort->getPrintLabel(),
        ]);
    }

    /**
     * Obtenir le document lié à une potion.
     */
    #[Route('/{personnage}/potion/{potion}/document', name: 'potion.document')]
    public function potionDocumentAction(Personnage $personnage, Potion $potion): BinaryFileResponse|RedirectResponse
    {
        $this->hasAccess($personnage);

        if (!$personnage->isKnownPotion($potion)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette potion !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->sendDocument($potion);
    }

    /**
     * Detail d'une potion.
     */
    #[Route('/{personnage}/potion/{potion}/detail', name: 'potion.detail')]
    public function potionDetailAction(Personnage $personnage, Potion $potion): RedirectResponse|Response
    {
        $this->hasAccess($personnage);

        if (!$personnage->isKnownPotion($potion)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette potion !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('potion/detail.twig', [
            'potion' => $potion,
            'personnage' => $personnage,
            'filename' => $potion->getPrintLabel(),
        ]);
    }
}
