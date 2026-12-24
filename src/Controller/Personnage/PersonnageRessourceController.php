<?php

declare(strict_types=1);

namespace App\Controller\Personnage;

use App\Controller\AbstractPersonnageController;
use App\Entity\Espece;
use App\Entity\ExperienceGain;
use App\Entity\HeroismeHistory;
use App\Entity\Personnage;
use App\Entity\PersonnageIngredient;
use App\Entity\PersonnageRessource;
use App\Entity\PugilatHistory;
use App\Entity\RenommeHistory;
use App\Enum\LangueSourceType;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Form\Personnage\PersonnageIngredientType;
use App\Form\Personnage\PersonnageOriginType;
use App\Form\Personnage\PersonnageRessourceType;
use App\Form\Personnage\PersonnageRichesseType;
use App\Form\Personnage\PersonnageUpdateHeroismeType;
use App\Form\Personnage\PersonnageUpdatePugilatType;
use App\Form\Personnage\PersonnageUpdateRenommeType;
use App\Form\PersonnageUpdateAgeType;
use App\Form\PersonnageXpType;
use App\Repository\AgeRepository;
use App\Repository\EspeceRepository;
use App\Repository\IngredientRepository;
use App\Repository\RessourceRepository;
use App\Security\MultiRolesExpression;
use App\Service\EspeceBonusService;
use App\Service\PersonnageVieillissementService;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Result;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Caractéristiques et ressources d'un personnage : XP, âge, héroïsme, pugilat, renommée, richesse, matériel, ingrédients, ressources, origine et espèces.
 */
#[Route('/personnage', name: 'personnage.')]
final class PersonnageRessourceController extends AbstractPersonnageController
{
    /**
     * Gestion des points d'expérience d'un personnage (pour les orgas).
     */
    #[Route('/{personnage}/xp', name: 'xp')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function adminXpAction(Request $request, #[MapEntity] Personnage $personnage): RedirectResponse|Response
    {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this->createForm(PersonnageXpType::class, [])->add('save', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            $xp = $personnage->getXp();

            $personnage->setXp($xp + $data['xp']);

            // historique
            $historique = new ExperienceGain();
            $historique->setOperationDate(new DateTime('NOW'));
            $historique->setXpGain($data['xp']);
            $historique->setExplanation($data['explanation']);
            $historique->setPersonnage($personnage);

            $this->entityManager->persist($personnage);
            $this->entityManager->persist($historique);
            $this->entityManager->flush();

            $this->log($historique, LogActionType::XP_ADD, true);

            $this->addFlash('success', 'Les points d\'expériences ont été ajoutés');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/xp.twig', [
            'personnage' => $personnage,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Modifier l'age d'un personnage.
     */
    #[Route('/{personnage}/updateAge', name: 'update.age')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateAgeAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        // TODO update route redirect to personnage Detail
        return $this->handleCreateOrUpdate($request, $personnage, PersonnageUpdateAgeType::class);
    }

    /** @param array<int, array<string, string|null>> $breadcrumb @param array<string, string> $routes @param array<string, string> $msg */
    protected function handleCreateOrUpdate(
        Request $request,
        object $entity,
        string $formClass,
        array $breadcrumb = [],
        array $routes = [],
        array $msg = [],
        ?callable $entityCallback = null,
    ): RedirectResponse|Response {
        return parent::handleCreateOrUpdate(
            request: $request,
            entity: $entity,
            formClass: $formClass,
            breadcrumb: $breadcrumb,
            routes: $routes,
            msg: [
                ...$msg,
                'entity' => $this->translator->trans('personnage'),
                'entity_added' => $this->translator->trans('Le personnage a été ajouté'),
                'entity_updated' => $this->translator->trans('Le personnage a été mis à jour'),
                'entity_deleted' => $this->translator->trans('Le personnage a été supprimé'),
                'entity_list' => $this->translator->trans('Liste des personnages'),
                'title_add' => $this->translator->trans('Ajouter un personnage'),
                'title_update' => $this->translator->trans('Modifier un personnage'),
            ],
            entityCallback: $entityCallback,
        );
    }

    #[Route('/vieillir', name: 'vieillir')]
    #[IsGranted(Role::ADMIN->value)]
    public function vieillirAction(Request $request, AgeRepository $ageRepository, PersonnageVieillissementService $vieillissementService): RedirectResponse|Response
    {
        $form = $this
            ->createFormBuilder()
            ->add('valider', SubmitType::class, [
                'label' => 'Faire vieillir tous les personnages',
                'attr' => ['class' => 'btn-danger'],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            foreach ($vieillissementService->vieillirTous() as $result) {
                $this->logger->info(match ($result::class) {
                    Personnage::class => \sprintf('Le personnage %d est mort de vieillesse', $result->getId()),
                    Result::class => \sprintf('%d Personnages vieillis', $result->rowCount()),
                    default => var_export($result, true),
                });
            }

            /* OLD :
             *
             * $personnages = $this->entityManager->getRepository(Personnage::class)->findAllVivant();
             * $token = $this->entityManager->getRepository(Token::class)->findOneByTag('VIEILLESSE');
             *
             * if (!$token) {
             * $this->addFlash('error', "Le jeton VIEILLESSE n'existe pas !");
             *
             * return $this->redirectToRoute('homepage', [], 303);
             * }
             *
             *
             * foreach ($personnages as $personnage) {
             * if (!$personnage->getVivant()) {
             * // un mort ça ne vieillit pas
             * continue;
             * }
             *
             * // donne un jeton vieillesse (mécanique v1 gardé pour le moment même si plus d'utilité dans le nouveau calcule)
             * $personnageHasToken = new PersonnageHasToken();
             * $personnageHasToken->setToken($token);
             * $personnageHasToken->setPersonnage($personnage);
             * $personnage->addPersonnageHasToken($personnageHasToken);
             * $this->entityManager->persist($personnageHasToken);
             *
             * $personnage->setAgeReel($personnage->getAgeReel() + 5); // ajoute 5 ans à l'age réél
             *
             * // TODO use while QUERY age = age + 5 and then get from elder
             * // TODO : ajouter une vérif des dates/chronology pour assurer qu'on ne vieillit qu'une fois par GN
             * $vieillissementService->checkDieOfOldAge($personnage);
             * // Seule les tranches d'age "mortel" évoluent
             * if ($personnage->getAge()->getId() < 6) {
             * $personnage->setAge($ageRepository->findOneByAgeReel($personnage->getAgeReel()));
             * }
             *
             * }
             *
             * $this->entityManager->flush();
             */

            $this->addFlash('success', 'Tous les personnages ont reçu un jeton vieillesse.');

            return $this->redirectToRoute('homepage', [], 303);
        }

        return $this->render('personnage/vieillir.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Modification de l'héroisme d'un personnage.
     */
    #[Route('/{personnage}/updateHeroisme', name: 'update.heroisme')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateHeroismeAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this->createForm(PersonnageUpdateHeroismeType::class)->add('save', SubmitType::class, [
            'label' => 'Valider les modifications',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $heroisme = $form->get('heroisme')->getData();
            $explication = $form->get('explication')->getData();

            $heroisme_history = new HeroismeHistory();

            $heroisme_history->setHeroisme($heroisme);
            $heroisme_history->setExplication($explication);
            $heroisme_history->setPersonnage($personnage);
            $personnage->addHeroisme($heroisme);

            $this->entityManager->persist($heroisme_history);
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
     * Modification du pugilat d'un personnage.
     */
    #[Route('/{personnage}/updatePugilat', name: 'update.pugilat')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdatePugilatAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this->createForm(PersonnageUpdatePugilatType::class)->add('save', SubmitType::class, [
            'label' => 'Valider les modifications',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $pugilat = $form->get('pugilat')->getData();
            $explication = $form->get('explication')->getData();

            $pugilat_history = new PugilatHistory();

            $pugilat_history->setPugilat($pugilat);
            $pugilat_history->setExplication($explication);
            $pugilat_history->setPersonnage($personnage);
            $personnage->addPugilat($pugilat);

            $this->entityManager->persist($pugilat_history);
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
     * Modification de la renommee du personnage.
     */
    #[Route('/{personnage}/updateRenomme', name: 'update.renomme')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateRenommeAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this->createForm(PersonnageUpdateRenommeType::class)->add('save', SubmitType::class, [
            'label' => 'Valider les modifications',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $renomme = $form->get('renomme')->getData();
            $explication = $form->get('explication')->getData();

            $renomme_history = new RenommeHistory();

            $renomme_history->setRenomme($renomme);
            $renomme_history->setExplication($explication);
            $renomme_history->setPersonnage($personnage);
            $personnage->addRenomme($renomme);

            $this->log($renomme_history, LogActionType::ADD_RENOMME);

            $this->entityManager->persist($renomme_history);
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
     * Modifie le matériel lié à un personnage.
     */
    #[Route('/{personnage}/updateMateriel', name: 'update.materiel')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE), message: 'You are not allowed to access to this.')]
    public function adminMaterielAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this
            ->createFormBuilder()
            ->add('materiel', TextareaType::class, [
                'required' => false,
                'data' => $personnage->getMateriel(),
                'attr' => [
                    'class' => 'tinymce',
                    'row' => 9,
                ],
            ])
            ->add('valider', SubmitType::class, ['label' => 'Valider', 'attr' => ['class' => 'btn btn-secondary mt-2']])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $personnage->setMateriel($data['materiel']);
            $this->entityManager->persist($personnage);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le personnage a été sauvegardé');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'enveloppe'], 303);
        }

        return $this->render('personnage/materiel.twig', [
            'personnage' => $personnage,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Modifie la liste des ingrédients.
     */
    #[Route('/{personnage}/updateIngredient', name: 'update.ingredient')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateIngredientAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        IngredientRepository $ingredientRepository,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $originalPersonnageIngredients = new ArrayCollection();

        /*
         * Crée un tableau contenant les objets personnageIngredient du groupe
         */
        foreach ($personnage->getPersonnageIngredients() as $personnageIngredient) {
            $originalPersonnageIngredients->add($personnageIngredient);
        }

        $form = $this->createForm(PersonnageIngredientType::class, $personnage);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $personnage = $form->getData();

            /*
             * Pour tous les ingredients
             */
            foreach ($personnage->getPersonnageIngredients() as $personnageIngredient) {
                if ($personnageIngredient->getNombre() < 1) {
                    $this->entityManager->remove($personnageIngredient);
                } else {
                    $personnageIngredient->setPersonnage($personnage);
                }
            }

            /*
             *  supprime la relation entre personnageIngredient et le personnage
             */
            foreach ($originalPersonnageIngredients as $personnageIngredient) {
                if (false !== $personnage->getPersonnageIngredients()->contains($personnageIngredient)) {
                    continue;
                }

                $this->entityManager->remove($personnageIngredient);
            }

            $random = $form->get('random')->getData();

            /*
             *  Gestion des ingrédients alloués au hasard
             */
            if ($random && $random > 0) {
                $ingredients = $ingredientRepository->findAllOrderedByLabel();
                shuffle($ingredients);
                $needs = new ArrayCollection(\array_slice($ingredients, 0, $random));

                foreach ($needs as $ingredient) {
                    $pi = new PersonnageIngredient();
                    $pi->setIngredient($ingredient);
                    $pi->setNombre(1);
                    $pi->setPersonnage($personnage);
                    $this->entityManager->persist($pi);
                }
            }

            $this->entityManager->persist($personnage);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le personnage a été sauvegardé.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'enveloppe'], 303);
        }

        return $this->render('personnage/ingredients.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    /**
     * Modifie l'origine d'un personnage.
     */
    #[Route('/{personnage}/updateOrigine', name: 'update.origine')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateOriginAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this->createForm(PersonnageOriginType::class, $personnage)->add('save', SubmitType::class, [
            'label' => "Valider l'origine du personnage",
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $personnage = $form->getData();

            // le personnage doit perdre les langues de son ancienne origine
            // et récupérer les langues de sa nouvelle origine
            foreach ($personnage->getPersonnageLangues() as $personnageLangue) {
                if (!\in_array($personnageLangue->getSource(), [LangueSourceType::ORIGINE->value, LangueSourceType::ORIGINE_SECONDAIRE->value], true)) {
                    continue;
                }

                $personnage->removePersonnageLangues($personnageLangue);
                $this->entityManager->remove($personnageLangue);
            }

            $newOrigine = $personnage->getTerritoire();
            foreach ($newOrigine->getLangues() as $langue) {
                $personnageLangue = $personnage->addLangueSource($langue, LangueSourceType::ORIGINE_SECONDAIRE);
                if (null !== $personnageLangue) {
                    $this->entityManager->persist($personnageLangue);
                }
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
     * Modifie la liste des ressources.
     */
    #[Route('/{personnage}/updateRessource', name: 'update.ressource')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateRessourceAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        RessourceRepository $ressourceRepository,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $originalPersonnageRessources = new ArrayCollection();

        /*
         *  Crée un tableau contenant les objets personnageIngredient du groupe
         */
        foreach ($personnage->getPersonnageRessources() as $personnageRessource) {
            $originalPersonnageRessources->add($personnageRessource);
        }

        $form = $this->createForm(PersonnageRessourceType::class, $personnage);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $personnage = $form->getData();

            /*
             * Pour toutes les ressources
             */
            foreach ($personnage->getPersonnageRessources() as $personnageRessource) {
                $personnageRessource->setPersonnage($personnage);
            }

            /*
             * supprime la relation entre personnageRessource et le personnage
             */
            foreach ($originalPersonnageRessources as $personnageRessource) {
                if (false !== $personnage->getPersonnageRessources()->contains($personnageRessource)) {
                    continue;
                }

                $this->entityManager->remove($personnageRessource);
            }

            $randomCommun = $form->get('randomCommun')->getData();

            /*
             *  Gestion des ressources communes alloués au hasard
             */
            if ($randomCommun && $randomCommun > 0) {
                $ressourceCommune = $ressourceRepository->findCommun();
                shuffle($ressourceCommune);
                $needs = new ArrayCollection(\array_slice($ressourceCommune, 0, $randomCommun));

                foreach ($needs as $ressource) {
                    $pr = new PersonnageRessource();
                    $pr->setRessource($ressource);
                    $pr->setNombre(1);
                    $pr->setPersonnage($personnage);
                    $this->entityManager->persist($pr);
                }
            }

            $randomRare = $form->get('randomRare')->getData();

            /*
             *  Gestion des ressources rares alloués au hasard
             */
            if ($randomRare && $randomRare > 0) {
                $ressourceRare = $ressourceRepository->findRare();
                shuffle($ressourceRare);
                $needs = new ArrayCollection(\array_slice($ressourceRare, 0, $randomRare));

                foreach ($needs as $ressource) {
                    $pr = new PersonnageRessource();
                    $pr->setRessource($ressource);
                    $pr->setNombre(1);
                    $pr->setPersonnage($personnage);
                    $this->entityManager->persist($pr);
                }
            }

            $this->entityManager->persist($personnage);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le personnage a été sauvegardé.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'enveloppe'], 303);
        }

        return $this->render('personnage/ressources.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    /**
     * Modifie la richesse.
     */
    #[Route('/{personnage}/updateRichesse', name: 'update.richesse')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminUpdateRichesseAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this->createForm(PersonnageRichesseType::class, $personnage);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $personnage = $form->getData();

            $this->entityManager->persist($personnage);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le personnage a été sauvegardé.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'enveloppe'], 303);
        }

        return $this->render('personnage/richesse.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    #[Route('/{personnage}/espece', name: 'espece')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function updateEspecesAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        EspeceBonusService $especeBonusService,
        EspeceRepository $especeRepository,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $especes = $especeRepository->findBy([], ['nom' => 'ASC']);

        $originalEspeces = [];
        foreach ($personnage->getEspeces() as $espece) {
            $originalEspeces[] = $espece;
        }

        $form = $this
            ->createFormBuilder()
            ->add('especes', EntityType::class, [
                'required' => true,
                'label' => 'Choisissez les espèces du personnage',
                'multiple' => true,
                'expanded' => true,
                'class' => Espece::class,
                'choices' => $especes,
                'label_html' => true,
                'choice_label' => static fn (Espece $espece) => ($espece->isSecret() ? '<i class="fa fa-user-secret text-warning"></i> secret - ' : '') . $espece->getNom(),
                'data' => $originalEspeces,
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Valider vos modifications',
                'attr' => ['class' => 'btn btn-secondary'],
            ])
            ->getForm();

        $form->handleRequest($request);

        /* @var Espece $espece * */
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $especesChanges = $data['especes'];

            // pour toutes les nouvelles espèces
            foreach ($especesChanges as $espece) {
                if ($personnage->getEspeces()->contains($espece)) {
                    continue;
                }

                $personnage->addEspece($espece);
                $especeBonusService->applyEspeceBonuses($personnage, $espece);
            }

            if (0 === \count($especesChanges)) {
                foreach ($personnage->getEspeces() as $espece) {
                    $especeBonusService->removeEspeceBonuses($personnage, $espece);
                    $personnage->removeEspece($espece);
                }
            } else {
                foreach ($originalEspeces as $espece) {
                    $found = false;

                    /** @var Espece $especeChange */
                    foreach ($especesChanges as $especeChange) {
                        if ($espece->getId() !== $especeChange->getId()) {
                            continue;
                        }

                        $found = true;
                        break;
                    }

                    if (!$found) {
                        $especeBonusService->removeEspeceBonuses($personnage, $espece);
                        $personnage->removeEspece($espece);
                    }
                }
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
}
