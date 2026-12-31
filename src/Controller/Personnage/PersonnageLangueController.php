<?php

declare(strict_types=1);

namespace App\Controller\Personnage;

use App\Controller\AbstractPersonnageController;
use App\Entity\Langue;
use App\Entity\Personnage;
use App\Entity\PersonnageLangues;
use App\Enum\LangueSourceType;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Enum\TriggerType;
use App\Security\MultiRolesExpression;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Langues d'un personnage.
 */
#[Route('/personnage', name: 'personnage.')]
final class PersonnageLangueController extends AbstractPersonnageController
{
    /**
     * Choix d'une nouvelle langue courante.
     */
    #[Route('/{personnage}/langueCourante', name: 'langueCourante')]
    public function langueCouranteAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage, [Role::ORGA, Role::ADMIN]);

        if (!$personnage->hasTrigger('LANGUE COURANTE')) {
            $this->addFlash('error', 'Désolé, vous ne pouvez pas choisir de langue courante supplémentaire.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $availableLangues = $this->personnageService->getAvailableLangues($personnage, 1);

        $form = $this
            ->createFormBuilder()
            ->add('langue', ChoiceType::class, [
                'required' => true,
                'label' => 'Choisissez votre nouvelle langue',
                'multiple' => false,
                'expanded' => true,
                'choices' => $availableLangues,
                'choice_label' => fn (Langue $langue): string => $langue->getLabel() . $this->langueCouleurSuffix($langue) . ' : ' . $langue->getDescription(),
            ])
            ->add('save', SubmitType::class, ['label' => 'Valider votre nouvelle langue'])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            /** @var Langue $langue */
            $langue = $data['langue'];

            $personnageLangue = $personnage->addLangueSource($langue, LangueSourceType::LITTERATURE);
            if (!$personnageLangue) {
                $this->addFlash('error', 'Le personnage connaît déjà cette langue.');

                return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
            }

            $this->entityManager->persist($personnageLangue);

            if ($trigger = $personnage->getTrigger(TriggerType::LANGUE_COURANTE)) {
                $trigger->consume((string) $langue, choixId: $langue->getId());
            }

            $this->log($personnageLangue, LogActionType::ADD_LANGUE);

            $this->entityManager->flush();

            $this->addFlash('success', 'Vos modifications ont été enregistrées.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/langueCourante.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    /**
     * Choix d'une nouvelle langue ancienne.
     */
    #[Route('/{personnage}/langueAncienne', name: 'langueAncienne')]
    public function langueAncienneAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage, [Role::ORGA, Role::ADMIN]);

        if (!$personnage->hasTrigger(TriggerType::LANGUE_ANCIENNE)) {
            $this->addFlash('error', 'Désolé, vous ne pouvez pas choisir de langue ancienne supplémentaire.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $availableLangues = $this->personnageService->getAvailableLangues($personnage, 0);

        $form = $this
            ->createFormBuilder()
            ->add('langue', ChoiceType::class, [
                'required' => true,
                'label' => 'Choisissez votre nouvelle langue',
                'multiple' => false,
                'expanded' => true,
                'choices' => $availableLangues,
                'choice_label' => fn (Langue $langue): string => $langue->getLabel() . $this->langueCouleurSuffix($langue) . ' : ' . $langue->getDescription(),
            ])
            ->add('save', SubmitType::class, ['label' => 'Valider votre nouvelle langue'])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            /** @var Langue $langue */
            $langue = $data['langue'];

            $personnageLangue = $personnage->addLangueSource($langue, LangueSourceType::LITTERATURE);
            if (!$personnageLangue) {
                $this->addFlash('error', 'Le personnage connaît déjà cette langue.');

                return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
            }

            $this->entityManager->persist($personnageLangue);

            if ($trigger = $personnage->getTrigger(TriggerType::LANGUE_ANCIENNE)) {
                $trigger->consume((string) $langue, choixId: $langue->getId());
            }

            $this->log($personnageLangue, LogActionType::ADD_LANGUE);

            $this->entityManager->flush();

            $this->addFlash('success', 'Vos modifications ont été enregistrées.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/langueAncienne.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    /**
     * Choix d'une nouvelle langue commune.
     */
    #[Route('/{personnage}/langueCommune', name: 'langueCommune')]
    public function langueCommuneAction(Request $request, Personnage $personnage): RedirectResponse|Response
    {
        $this->hasAccess($personnage, [Role::ORGA, Role::ADMIN]);

        if (!$personnage->hasTrigger(TriggerType::LANGUE_COURANTE)) {
            $this->addFlash('error', 'Désolé, vous ne pouvez pas choisir de langue commune supplémentaire.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $availableLangues = $this->personnageService->getAvailableLangues($personnage, 2);

        $form = $this
            ->createFormBuilder()
            ->add('langue', ChoiceType::class, [
                'required' => true,
                'label' => 'Choisissez votre nouvelle langue',
                'multiple' => false,
                'expanded' => true,
                'choices' => $availableLangues,
                'choice_label' => fn (Langue $langue): string => $langue->getLabel() . $this->langueCouleurSuffix($langue) . ' : ' . $langue->getDescription(),
            ])
            ->add('save', SubmitType::class, ['label' => 'Valider votre nouvelle langue'])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            /** @var Langue $langue */
            $langue = $data['langue'];

            $personnageLangue = $personnage->addLangueSource($langue, LangueSourceType::LITTERATURE);
            if (!$personnageLangue) {
                $this->addFlash('error', 'Le personnage connaît déjà cette langue.');

                return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
            }

            $this->entityManager->persist($personnageLangue);

            if ($trigger = $personnage->getTrigger(TriggerType::LANGUE_COURANTE)) {
                $trigger->consume((string) $langue, choixId: $langue->getId());
            }

            $this->log($personnageLangue, LogActionType::ADD_LANGUE);

            $this->entityManager->flush();

            $this->addFlash('success', 'Vos modifications ont été enregistrées.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/langueCommune.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    /**
     * Retire une langue d'un personnage.
     */
    #[Route('/{personnage}/deleteLangue/{personnageLangue}', name: 'delete.langue')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminRemoveLangueAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnageLangues $personnageLangue,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this
            ->createFormBuilder()
            ->add('save', SubmitType::class, [
                'label' => 'Retirer la langue',
                'attr' => ['class' => 'btn btn-secondary'],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->remove($personnageLangue);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le personnage a été sauvegardé.');

            return $this->redirectToRoute('personnage.update.langue', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/removeLangue.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'personnageLangue' => $personnageLangue,
        ]);
    }

    /**
     * Modification de la mention (source) d'une langue d'un personnage.
     */
    #[Route('/{personnage}/editLangue/{personnageLangue}', name: 'edit.langue')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminEditLangueAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        PersonnageLangues $personnageLangue,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this
            ->createFormBuilder()
            ->add('source', ChoiceType::class, [
                'required' => true,
                'label' => 'Mention (source) de la langue',
                'choices' => array_flip(LangueSourceType::getLabels()),
                'data' => $personnageLangue->getSource(),
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Valider vos modifications',
                'attr' => ['class' => 'btn btn-secondary'],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            foreach ($personnage->getPersonnageLangues() as $autre) {
                if ($autre !== $personnageLangue && $autre->getLangue()?->getId() === $personnageLangue->getLangue()?->getId() && $autre->getSource() === $data['source']) {
                    $this->addFlash('error', 'Cette langue existe déjà avec cette source.');

                    return $this->redirectToRoute('personnage.update.langue', ['personnage' => $personnage->getId()], 303);
                }
            }

            $personnageLangue->setSource($data['source']);
            $this->log($personnageLangue, LogActionType::ADD_LANGUE);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le personnage a été sauvegardé.');

            return $this->redirectToRoute('personnage.update.langue', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/editLangue.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
            'personnageLangue' => $personnageLangue,
        ]);
    }

    /**
     * Obtenir le document lié à une langue.
     */
    #[Route('/{personnage}/langue/{langue}/document', name: 'langue.document')]
    public function langueDocumentAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Langue $langue,
    ): BinaryFileResponse|RedirectResponse {
        $this->hasAccess($personnage);

        if (!$this->personnageService->isKnownLangue($personnage, $langue)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette langue !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->sendDocument($langue);
    }

    /**
     * Page de gestion des langues d'un personnage : liste, ajout (avec source et tag de
     * trigger), modification de la source et retrait par ligne.
     */
    #[Route('/{personnage}/updateLangue', name: 'update.langue')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function updateLangueAction(Request $request, #[MapEntity] Personnage $personnage): RedirectResponse|Response
    {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        // Tags de trigger « langue » encore disponibles sur le personnage (source LITTERATURE)
        $langueTriggerTags = [TriggerType::LANGUE_COURANTE->value, TriggerType::LANGUE_ANCIENNE->value];
        $triggerTagChoices = [];
        foreach ($personnage->getPersonnageTriggers() as $personnageTrigger) {
            $tag = $personnageTrigger->getTag();
            $value = $tag instanceof TriggerType ? $tag->value : $tag;
            if (\in_array($value, $langueTriggerTags, true)) {
                $triggerTagChoices[$value] = $value;
            }
        }

        $form = $this
            ->createFormBuilder()
            ->add('langue', EntityType::class, [
                'required' => true,
                'label' => 'Langue à ajouter',
                'class' => Langue::class,
                'autocomplete' => true,
                'choice_label' => fn (Langue $langue): string => $langue->getLabel() . $this->langueCouleurSuffix($langue),
                'query_builder' => static fn (EntityRepository $er) => $er
                    ->createQueryBuilder('l')
                    ->addSelect('g')
                    ->leftJoin('l.groupeLangue', 'g')
                    ->addOrderBy('l.secret', 'ASC')
                    ->addOrderBy('l.diffusion', 'DESC')
                    ->addOrderBy('l.label', 'ASC'),
            ])
            ->add('source', ChoiceType::class, [
                'required' => true,
                'label' => 'Source',
                'choices' => array_flip(LangueSourceType::getLabels()),
                'data' => LangueSourceType::ADMIN->value,
            ])
            ->add('triggerTag', ChoiceType::class, [
                'required' => false,
                'label' => 'Trigger consommé (uniquement pour la source Littérature)',
                'placeholder' => 'Aucun',
                'choices' => $triggerTagChoices,
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Ajouter la langue',
                'attr' => ['class' => 'btn btn-secondary'],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            /** @var Langue $langue */
            $langue = $data['langue'];
            $source = $data['source'];
            $triggerTag = $data['triggerTag'] ?? null;

            if ($personnage->isKnownLanguage($langue)) {
                $this->addFlash('error', 'Le personnage connaît déjà cette langue.');

                return $this->redirectToRoute('personnage.update.langue', ['personnage' => $personnage->getId()], 303);
            }

            $personnageLangue = $personnage->addLangueSource($langue, $source, LangueSourceType::LITTERATURE->value === $source ? $triggerTag : null);

            // Pour une langue de littérature, on trace et consomme le trigger choisi
            if (LangueSourceType::LITTERATURE->value === $source && $triggerTag) {
                if ($trigger = $personnage->getTrigger($triggerTag)) {
                    $trigger->consume((string) $langue, choixId: $langue->getId());
                }
            }

            if (null === $personnageLangue) {
                $this->addFlash('error', 'La langue n\'a pas pu être ajoutée.');

                return $this->redirectToRoute('personnage.update.langue', ['personnage' => $personnage->getId()], 303);
            }

            $this->entityManager->persist($personnageLangue);
            $this->log($personnageLangue, LogActionType::ADD_LANGUE);
            $this->entityManager->flush();

            $this->addFlash('success', 'La langue a été ajoutée.');

            return $this->redirectToRoute('personnage.update.langue', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/langues.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    /**
     * Couleur de la famille de langue entre parenthèses, visible des scénaristes et orgas (et plus) uniquement.
     */
    private function langueCouleurSuffix(Langue $langue): string
    {
        if (!$this->isGranted(Role::SCENARISTE->value) && !$this->isGranted(Role::ORGA->value)) {
            return '';
        }

        $couleur = $langue->getGroupeLangue()->getCouleur();

        return '' === $couleur ? '' : ' (' . $couleur . ')';
    }
}
