<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Classe;
use App\Entity\ExperienceGain;
use App\Entity\ExperienceUsage;
use App\Entity\Item;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnageLangues;
use App\Entity\PersonnagesReligions;
use App\Entity\User;
use App\Entity\XpReport;
use App\Enum\PersonnageRoleType;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Form\Personnage\PersonnageItemType;
use App\Form\PersonnageDeleteType;
use App\Form\PersonnageFindType;
use App\Form\PersonnageStatutType;
use App\Form\PersonnageType;
use App\Form\PersonnageUpdateType;
use App\Manager\GroupeManager;
use App\Repository\AgeRepository;
use App\Repository\ClasseRepository;
use App\Repository\EnveloppeLigneRepository;
use App\Repository\ParticipantRepository;
use App\Repository\PersonnageRepository;
use App\Repository\TerritoireRepository;
use App\Repository\UserRepository;
use App\Repository\XpReportRepository;
use App\Security\MultiRolesExpression;
use App\Service\FiliationVisibiliteService;
use App\Service\ConsultationObjetService;
use App\Service\CreationPersonnageService;
use App\Service\XpReportCalculateur;
use App\Service\XpReportException;
use App\Service\XpReportService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\NotBlank;

#[Route('/personnage', name: 'personnage.')]
class PersonnageController extends AbstractPersonnageController
{
    // contient la liste des colonnes
    /** @var array<string, array<string, mixed>> */
    protected array $columnDefinitions = [
        'colId' => ['label' => '#', 'fieldName' => 'id', 'sortFieldName' => 'id', 'tooltip' => 'Numéro d\'identifiant'],
        'colStatut' => [
            'label' => 'S',
            'fieldName' => 'status',
            'canOrder' => false,
            'sortFieldName' => 'status',
            'tooltip' => 'Statut',
        ],
        'colNom' => [
            'label' => 'Nom',
            'fieldName' => 'nom',
            'sortFieldName' => 'nom',
            'tooltip' => 'Nom et surnom du personnage',
        ],
        'colClasse' => [
            'label' => 'Classe',
            'fieldName' => 'classe',
            'sortFieldName' => 'classe',
            'tooltip' => 'Classe du personnage',
        ],
        'colGroupe' => [
            'label' => 'Groupe',
            'fieldName' => 'groupe',
            'sortFieldName' => 'groupe',
            'tooltip' => 'Dernier GN - Groupe participant',
        ],
        'colRenommee' => [
            'label' => 'Renommée',
            'fieldName' => 'renomme',
            'sortFieldName' => 'renomme',
            'tooltip' => 'Points de renommée',
            'canOrder' => false,
        ],
        'colPugilat' => [
            'label' => 'Pugilat',
            'fieldName' => 'pugilat',
            'sortFieldName' => 'pugilat',
            'tooltip' => 'Points de pugilat',
            'canOrder' => false,
        ],
        'colHeroisme' => [
            'label' => 'Héroïsme',
            'fieldName' => 'heroisme',
            'sortFieldName' => 'heroisme',
            'tooltip' => 'Points d\'héroisme',
            'canOrder' => false,
        ],
        'colUser' => [
            'label' => 'Utilisateur',
            'fieldName' => 'user',
            'sortFieldName' => 'user',
            'tooltip' => 'Liste des utilisateurs (Nom et prénom) par GN',
            'canOrder' => false,
        ],
        'colXp' => [
            'label' => 'Points d\'expérience',
            'fieldName' => 'xp',
            'sortFieldName' => 'xp',
            'tooltip' => 'Points d\'expérience actuels sur le total max possible',
        ],
        'colHasAnomalie' => [
            'label' => 'Ano.',
            'fieldName' => 'hasAnomalie',
            'sortFieldName' => 'hasAnomalie',
            'tooltip' => 'Une pastille orange indique une anomalie',
            'canOrder' => false,
        ],
    ];

    #[Route('/admin/{personnage}/detail', name: 'legacy.detail', requirements: ['personnage' => Requirement::DIGITS])]
    #[IsGranted(Role::USER->value)]
    public function actionLegacyDetail(#[MapEntity] Personnage $personnage): RedirectResponse
    {
        return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'general'], 301);
    }

    /**
     * Ajout d'un personnage (orga seulement).
     * Depuis le Search HEADER uniquement.
     */
    #[Route('/admin/add', name: 'admin.add')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function adminAddAction(
        Request $request,
        CreationPersonnageService $creationPersonnage,
        AgeRepository $ageRepository,
        ClasseRepository $classeRepository,
        ParticipantRepository $participantRepository,
        TerritoireRepository $territoireRepository,
    ): Response {
        $this->denyAccessUnlessGranted('PERSONNAGE_CREATE');
        $personnage = new Personnage();
        $gnActif = GroupeManager::getGnActif($this->entityManager);

        $participant = $request->query->get('participant');
        if (!$participant) {
            // essaye de récupérer le participant du gn actif

            if ($gnActif) {
                $participant = $this->getUser()?->getParticipant($gnActif);
            }

            if (!$participant) {
                // sinon récupère le dernier dans la liste
                $participant = $this->getUser()?->getLastParticipant();
            }
        } else {
            $participant = $participantRepository->find($participant);
        }

        $form = $this->createForm(PersonnageType::class, $personnage)->add('classe', EntityType::class, [
            'label' => 'Classes disponibles',
            'choice_label' => 'label',
            'class' => Classe::class,
            'placeholder' => '— Choisir une classe —',
            'constraints' => [new NotBlank(message: 'Veuillez choisir une classe.')],
        ])->add('save', SubmitType::class, ['label' => 'Sauvegarder']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Personnage $personnage */
            $personnage = $form->getData();
            $participant = $participant instanceof Participant ? $participant : null;
            // XP et événements du GN actif ; une participation à un autre GN ne sert qu'à ranger le personnage
            $participationActive = null !== $participant && (null === $gnActif || $participant->getGn()->getId() === $gnActif->getId()) ? $participant : null;
            $erreur = $creationPersonnage->initialiser($personnage, $participant?->getUser(), $participationActive, PersonnageRoleType::PRINCIPAL, null, $gnActif ?? $participant?->getGn());
            if (null !== $erreur) {
                $this->addFlash('error', $erreur);

                return $this->redirectToRoute('homepage', [], 303);
            }

            if ($participant) {
                $participant->setPersonnage($personnage);

                if ($participant->getGroupe()) {
                    $personnage->setGroupe($participant->getGroupe());
                }
            }

            $this->entityManager->persist($personnage);
            if ($participant) {
                $this->entityManager->persist($participant);
            }

            $this->entityManager->flush();

            $this->addFlash('success', 'Votre personnage a été sauvegardé.');
            if ($participant && $participant->getGroupe()) {
                return $this->redirectToRoute('groupe.detail', ['groupe' => $participant->getGroupe()->getId()], 303);
            }

            return $this->redirectToRoute('homepage', [], 303);
        }

        $classes = $classeRepository->findAllCreation();

        return $this->render('personnage/add.twig', [
            'form' => $form->createView(),
            'participant' => $participant,
            'ages' => $ageRepository->findAllOnCreation(),
            'classes' => array_unique($classes),
            'territoires' => $territoireRepository->findRoot(),
            'gn' => $participant?->getGn() ?? $gnActif,
        ]);
    }

    /**
     * Supression d'un personnage (orga seulement).
     */
    #[Route('/{personnage}/delete', name: 'delete')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminDeleteAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this->createForm(PersonnageDeleteType::class, $personnage)->add('delete', SubmitType::class, [
            'label' => 'Supprimer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            foreach ($personnage->getExperienceGains() as $xp) {
                $personnage->removeExperienceGain($xp);
                $this->entityManager->remove($xp);
            }

            foreach ($personnage->getExperienceUsages() as $xp) {
                $personnage->removeExperienceUsage($xp);
                $this->entityManager->remove($xp);
            }

            foreach ($personnage->getMembres() as $membre) {
                $personnage->removeMembre($membre);
                $this->entityManager->remove($membre);
            }

            foreach ($personnage->getPersonnagesReligions() as $personnagesReligions) {
                $personnage->removePersonnagesReligions($personnagesReligions);
                $this->entityManager->remove($personnagesReligions);
            }

            foreach ($personnage->getPostulants() as $postulant) {
                $personnage->removePostulant($postulant);
                $this->entityManager->remove($postulant);
            }

            foreach ($personnage->getPersonnageLangues() as $personnageLangue) {
                $personnage->removePersonnageLangues($personnageLangue);
                $this->entityManager->remove($personnageLangue);
            }

            foreach ($personnage->getPersonnageTriggers() as $trigger) {
                $personnage->removePersonnageTrigger($trigger);
                $this->entityManager->remove($trigger);
            }

            foreach ($personnage->getPersonnageBackgrounds() as $background) {
                $personnage->removePersonnageBackground($background);
                $this->entityManager->remove($background);
            }

            foreach ($personnage->getPersonnageHasTokens() as $token) {
                $personnage->removePersonnageHasToken($token);
                $this->entityManager->remove($token);
            }

            foreach ($personnage->getPersonnageChronologie() as $chronologie) {
                $this->entityManager->remove($chronologie);
            }

            foreach ($personnage->getParticipants() as $participant) {
                $participant->setPersonnage();
                $this->entityManager->persist($participant);
            }

            // Dissocie les utilisateurs rattachés (user.personnage_id, FK en ON DELETE RESTRICT)
            $detachedUserIds = [];
            foreach ($personnage->getUsers() as $user) {
                $detachedUserIds[] = $user->getId();
                $user->setPersonnage(null);
                $this->entityManager->persist($user);
            }

            // La suppression est tracée par DeletionLogListener ; on y ajoute les utilisateurs détachés
            $this->annotateDeletion($personnage, null, ['detached_user_ids' => $detachedUserIds]);

            $personnageId = $personnage->getId();
            $this->entityManager->remove($personnage);

            $this->entityManager->wrapInTransaction(function () use ($personnageId): void {
                $connection = $this->entityManager->getConnection();
                // Participations aux inter-jeux (entité InterJeuPersonnage sans relation inverse sur Personnage)
                $connection->executeStatement('DELETE FROM inter_jeu_personnage WHERE personnage_id = :id', ['id' => $personnageId]);

                // Chronologie : la collection ORM ne ramène que les lignes de discriminant « extended ».
                // Une ligne d'un autre discriminant (héritée de l'ancien schéma) échappe au remove() et
                // bloque la suppression du personnage (FK personnage_id en RESTRICT) : purge par SQL.
                $connection->executeStatement('DELETE FROM personnages_chronologie WHERE personnage_id = :id', ['id' => $personnageId]);

                $this->entityManager->flush();
            });

            $this->addFlash('success', 'Le personnage a été supprimé.');

            return $this->redirectToRoute('homepage', [], 303);
        }

        return $this->render('personnage/delete.twig', [
            'form' => $form->createView(),
            'personnage' => $personnage,
        ]);
    }

    /**
     * Duplique un personnage (copie classe, compétences, religions, origines, langues, XP, scénariste).
     * Sans rattacher de joueur ni de trombine. Accessible à l'admin et au scénariste.
     */
    #[Route('/{personnage}/duplicate', name: 'duplicate', requirements: ['personnage' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function duplicateAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $defaultName = 'Copie de ' . $personnage->getNom();

        if ($request->isMethod('POST')) {
            $nom = trim((string) $request->request->get('nom', $defaultName));
            if ('' === $nom) {
                $nom = $defaultName;
            }

            $newPersonnage = new Personnage();
            $newPersonnage->setNom($nom);
            $newPersonnage->setSurnom($personnage->getSurnom());
            $newPersonnage->setClasse($personnage->getClasse());
            $newPersonnage->setAge($personnage->getAge());
            $newPersonnage->setGenre($personnage->getGenre());
            $newPersonnage->setIntrigue($personnage->getIntrigue());
            $newPersonnage->setXp($personnage->getXp());
            $newPersonnage->setVivant(true);
            $newPersonnage->setScenariste($this->getUser());
            if ($personnage->getTerritoire()) {
                $newPersonnage->setTerritoire($personnage->getTerritoire());
            }

            $this->entityManager->persist($newPersonnage);

            // Compétences : Competence est le côté propriétaire du ManyToMany,
            // il faut passer par Competence::addPersonnage() pour persister la relation.
            foreach ($personnage->getCompetences() as $competence) {
                $competence->addPersonnage($newPersonnage);
            }

            // Religions (OneToMany via PersonnagesReligions)
            foreach ($personnage->getPersonnagesReligions() as $pr) {
                $newPr = new PersonnagesReligions();
                $newPr->setPersonnage($newPersonnage);
                $newPr->setReligion($pr->getReligion());
                $newPr->setReligionLevel($pr->getReligionLevel());
                $this->entityManager->persist($newPr);
                $newPersonnage->addPersonnagesReligions($newPr);
            }

            // Langues (OneToMany via PersonnageLangues)
            foreach ($personnage->getPersonnageLangues() as $pl) {
                $newPl = new PersonnageLangues();
                $newPl->setPersonnage($newPersonnage);
                $newPl->setLangue($pl->getLangue());
                $newPl->setSource($pl->getSource());
                $this->entityManager->persist($newPl);
                $newPersonnage->addPersonnageLangues($newPl);
            }

            // Données d'enveloppe : sorts, potions, prières, technologies, connaissances, domaines
            foreach ($personnage->getSorts() as $sort) {
                $newPersonnage->addSort($sort);
            }
            foreach ($personnage->getPotions() as $potion) {
                $newPersonnage->addPotion($potion);
            }
            foreach ($personnage->getPrieres() as $priere) {
                $newPersonnage->addPriere($priere);
            }
            foreach ($personnage->getTechnologies() as $technologie) {
                $newPersonnage->addTechnologie($technologie);
            }
            foreach ($personnage->getConnaissances() as $connaissance) {
                $newPersonnage->addConnaissance($connaissance);
            }
            foreach ($personnage->getDomaines() as $domaine) {
                $newPersonnage->addDomaine($domaine);
            }

            // Gains XP
            foreach ($personnage->getExperienceGains() as $gain) {
                $newGain = new ExperienceGain();
                $newGain->setPersonnage($newPersonnage);
                $newGain->setXpGain($gain->getXpGain());
                $newGain->setExplanation($gain->getExplanation());
                $newGain->setOperationDate($gain->getOperationDate());
                $this->entityManager->persist($newGain);
                $newPersonnage->addExperienceGain($newGain);
            }

            // Usages XP
            foreach ($personnage->getExperienceUsages() as $usage) {
                $newUsage = new ExperienceUsage();
                $newUsage->setPersonnage($newPersonnage);
                $newUsage->setXpUse($usage->getXpUse());
                $newUsage->setCompetence($usage->getCompetence());
                $newUsage->setExplanation($usage->getExplanation());
                $newUsage->setPersonnageDonataire($usage->getPersonnageDonataire());
                $newUsage->setOperationDate($usage->getOperationDate());
                $newUsage->setDeletedAt($usage->getDeletedAt());
                $this->entityManager->persist($newUsage);
                $newPersonnage->addExperienceUsage($newUsage);
            }

            $this->entityManager->flush();

            $this->log([
                'personnage_source_id' => $personnage->getId(),
                'personnage_copie_id' => $newPersonnage->getId(),
            ], LogActionType::DUPLICATE_PERSONNAGE);

            $this->addFlash('success', 'Le personnage « ' . $newPersonnage->getNom() . ' » a été créé par duplication.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $newPersonnage->getId()], 303);
        }

        return $this->render('personnage/personnageDuplicate.twig', [
            'personnage' => $personnage,
            'defaultName' => $defaultName,
        ]);
    }

    /**
     * Affiche le détail d'un personnage (pour les orgas).
     */
    // #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]

    /**
     * Modification du statut d'un personnage.
     */
    #[Route('/{personnage}/statut', name: 'statut')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function adminStatutAction(
        Request $request,
        XpReportRepository $xpReportRepository,
        XpReportCalculateur $xpReportCalculateur,
        XpReportService $xpReportService,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        // Un mort dont le bonus d'XP est transmis ne revient pas à la vie, sauf décision d'un administrateur
        // qui retire alors le bonus (motif obligatoire).
        $xpReport = $personnage->getVivant() ? null : $xpReportRepository->findOneByMort($personnage);
        $estAdmin = $this->isGranted(Role::ADMIN->value);

        $form = $this->createForm(PersonnageStatutType::class, $personnage);
        if ($xpReport instanceof XpReport && $estAdmin) {
            $form
                ->add('confirmerRetraitBonus', CheckboxType::class, [
                    'mapped' => false,
                    'required' => false,
                    'label' => \sprintf('Je confirme le retrait du bonus de %d XP transmis à %s', $xpReport->getXpReporte(), $xpReport->getPersonnageBeneficiaire()->getIdentity(withId: false)),
                ])
                ->add('motifRetraitBonus', TextType::class, [
                    'mapped' => false,
                    'required' => false,
                    'label' => 'Motif du retrait du bonus (obligatoire pour ressusciter)',
                ]);
        }
        $form->add('submit', SubmitType::class, [
            'label' => 'Valider',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $xpReport instanceof XpReport && $personnage->getVivant()) {
            // Résurrection demandée alors que le bonus a été transmis.
            $motifRetrait = $form->has('motifRetraitBonus') ? trim((string) $form->get('motifRetraitBonus')->getData()) : '';
            $confirme = $form->has('confirmerRetraitBonus') && (bool) $form->get('confirmerRetraitBonus')->getData();
            if (!$estAdmin || !$confirme || '' === $motifRetrait) {
                $this->entityManager->refresh($personnage);
                $this->addFlash(
                    'danger',
                    $estAdmin
                        ? 'Ce personnage a transmis son bonus d\'XP : confirmez son retrait et indiquez un motif pour le ressusciter.'
                        : 'Ce personnage est mort et a transmis son bonus d\'XP : il ne peut pas revenir à la vie. Seul un administrateur peut l\'autoriser, en retirant le bonus.',
                );

                return $this->redirectToRoute('personnage.statut', ['personnage' => $personnage->getId()], 303);
            }

            try {
                $xpReportService->annuler($xpReport, $this->getUser() instanceof User ? $this->getUser() : null, 'Résurrection du personnage : ' . $motifRetrait);
            } catch (XpReportException $exception) {
                $this->entityManager->refresh($personnage);
                $this->addFlash('danger', $exception->getMessage());

                return $this->redirectToRoute('personnage.statut', ['personnage' => $personnage->getId()], 303);
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $personnage = $form->getData();
            $evenement = !$personnage->getVivant() ? 'Mort violente' : 'Résurrection';

            // TODO: Trouver comment avoir la date du GN

            $this->entityManager->persist($personnage);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le statut du personnage a été modifié');

            // Mort sans report : le scénariste décide tout de suite du bonus d'XP.
            if (!$personnage->getVivant() && null === $xpReportRepository->findOneByMort($personnage) && $xpReportCalculateur->montants($personnage)[XpReportCalculateur::MODE_TIERS] > 0) {
                $this->addFlash('info', 'Ce personnage laisse un bonus d\'XP : choisissez son destinataire.');

                return $this->redirectToRoute('personnage.xp.report.admin', ['personnage' => $personnage->getId()], 303);
            }

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/statut.twig', [
            'personnage' => $personnage,
            'form' => $form->createView(),
            'xpReport' => $xpReport,
        ]);
    }

    #[Route('/{personnage}/detail/{tab}', name: 'detail.tab', requirements: [
        'personnage' => Requirement::DIGITS,
        'tab' => Requirement::ASCII_SLUG,
    ])]
    #[Route('/{personnage}', name: 'detail', requirements: ['personnage' => Requirement::DIGITS])]
    #[IsGranted(Role::USER->value)]
    public function detailAction(
        #[MapEntity]
        Personnage $personnage,
        EnveloppeLigneRepository $enveloppeLigneRepository,
        FiliationVisibiliteService $filiationVisibilite,
        string $tab = 'general',
    ): Response {
        // Fiche publique: Disabled for now
        // $isAdmin = $this->isGranted(Role::SCENARISTE->value) || $this->isGranted(Role::ORGA->value);

        // Fiche pour le PJ ou admin
        $this->hasAccess($personnage, [Role::SCENARISTE, Role::ORGA]);

        // Ensure human
        if ($personnage->getEspeces()->isEmpty()) {
            $personnage->addEspece($this->personnageService->getHumanEspece());
            $this->entityManager->persist($personnage);
            $this->entityManager->flush();
        }

        if (!$this->container->get('twig')->getLoader()->exists('personnage/fragment/tab_' . $tab . '.twig')) {
            $tab = 'general';
        }
        if (!$this->can(self::IS_ADMIN) && 'enveloppe' === $tab) {
            $tab = 'general';
        }

        return $this->render('personnage/detail.twig', [
            'personnage' => $personnage,
            'filiation' => $filiationVisibilite->filiation($personnage),
            'langueMateriel' => $personnage->getLangueMateriel(),
            'participant' => $personnage->getLastParticipant(),
            'tab' => $tab,
            'enveloppeLignes' => 'enveloppe' === $tab ? $enveloppeLigneRepository->findParPersonnage($personnage) : [],
        ]);
    }

    /**
     * Gestion des objets lié à un personnage.
     */
    #[Route('/{personnage}/items', name: 'items')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE, Role::SCENARISTE))]
    public function itemAction(Request $request, #[MapEntity] Personnage $personnage): RedirectResponse|Response
    {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this->createForm(PersonnageItemType::class, $personnage)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $personnage = $form->getData();
            $this->entityManager->persist($personnage);
            $this->entityManager->flush();

            $this->addFlash('success', 'L\'objet a été ajouté au personnage.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'enveloppe'], 303);
        }

        return $this->render('personnage/items.twig', [
            'personnage' => $personnage,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{personnage}/item/{item}', name: 'item.detail')]
    #[IsGranted(Role::USER->value)]
    public function itemDetailAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Item $item,
        ConsultationObjetService $consultation,
    ): RedirectResponse|Response {
        // Son propre personnage, ou un organisateur : sinon un identifiant changé dans l'URL suffisait à lire l'objet d'autrui
        $this->hasAccess($personnage, [Role::ORGA, Role::REGLE, Role::SCENARISTE]);

        /** @var User $user */
        $user = $this->getUser();
        $autorise = $consultation->consulter($personnage, $item, $user);
        $this->setCan(self::CAN_READ, $autorise);
        $this->setCan(self::CAN_READ_PRIVATE, $personnage->isKnownItem($item));

        if (!$autorise) {
            $this->addFlash('error', 'Désolé, vous ne pouvez pas consulter cet objet.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/item.twig', [
            'personnage' => $personnage,
            'item' => $item,
        ]);
    }

    /**
     * Liste des personnages.
     */
    #[Route('/list', name: 'list')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function listAction(Request $request): Response
    {
        // handle the request and return an array containing the parameters for the view
        $viewParams = $this->getSearchViewParameters($request, 'personnage.list');

        return $this->render('personnage/list.twig', $viewParams);
    }

    /**
     * Retourne le tableau de paramètres à utiliser pour l'affichage de la recherche des personnages.
     *
     * @param array<int, string> $columnKeys
     *
     * @return array<string, mixed>
     */
    public function getSearchViewParameters(Request $request, string $routeName, array $columnKeys = []): array
    {
        // récupère les filtres et tris de recherche + pagination renseignés dans le formulaire
        $tri = $this->getRequestTri([...$this->entityManager->getClassMetadata(Personnage::class)->getFieldNames(), 'groupe', 'classe']);
        $limit = $this->getRequestLimit();
        $offset = ($this->getRequestPage() - 1) * $limit;
        $criteria = [];

        // Un filtre envoyé sous forme de tableau (URL modifiée à la main) est ignoré
        $formData = array_filter($request->query->all('personnage_find'), is_scalar(...));
        $religion = isset($formData['religion'])
            ? $this->entityManager->find('App\Entity\Religion', $formData['religion'])
            : null;
        $competence = isset($formData['competence'])
            ? $this->entityManager->find('App\Entity\Competence', $formData['competence'])
            : null;
        $classe = isset($formData['classe'])
            ? $this->entityManager->find('App\Entity\Classe', $formData['classe'])
            : null;
        $groupe = isset($formData['groupe'])
            ? $this->entityManager->find('App\Entity\Groupe', $formData['groupe'])
            : null;
        $gnFiltre = isset($formData['gn'])
            ? $this->entityManager->find(\App\Entity\Gn::class, $formData['gn'])
            : null;
        $scenariste = isset($formData['scenariste'])
            ? $this->entityManager->find('App\Entity\User', $formData['scenariste'])
            : null;
        $scenaristeDirect = $request->query->get('scenariste_direct')
            ? $this->entityManager->find('App\Entity\User', (int) $request->query->get('scenariste_direct'))
            : null;
        $langue = isset($formData['langue'])
            ? $this->entityManager->find(\App\Entity\Langue::class, $formData['langue'])
            : null;
        $origine = isset($formData['origine'])
            ? $this->entityManager->find(\App\Entity\Territoire::class, $formData['origine'])
            : null;
        $espece = isset($formData['espece'])
            ? $this->entityManager->find(\App\Entity\Espece::class, $formData['espece'])
            : null;
        $sansJoueur = (bool) $request->query->get('sans_joueur');
        $vivant = $formData['vivant'] ?? null;
        $bracelet = $formData['bracelet'] ?? null;

        // construit le formulaire contenant les filtres de recherche
        $form = $this->createForm(PersonnageFindType::class, null, [
            'data' => [
                'religion' => $religion,
                'classe' => $classe,
                'competence' => $competence,
                'groupe' => $groupe,
                'gn' => $gnFiltre,
                'scenariste' => $scenariste,
                'vivant' => $vivant,
                'bracelet' => $bracelet,
                'langue' => $langue,
                'origine' => $origine,
                'espece' => $espece,
            ],
            'method' => 'get',
            'csrf_protection' => false,
        ]);

        $form->handleRequest($request);

        // récupère les nouveaux filtres de recherche
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $type = $data['type'];
            $value = $data['value'];
            if ($value !== null && $value !== '') {
                if (empty($type)) {
                    $criteria['all'] = $value;
                } else {
                    $criteria[$type] = $value;
                }
            }
        }
        if ($religion) {
            $criteria['religion'] = $religion->getId();
        }
        if ($competence) {
            $criteria['competence'] = $competence->getId();
        }
        if ($classe) {
            $criteria['classe'] = $classe->getId();
        }
        if ($groupe) {
            $criteria['groupe'] = $groupe->getId();
        }
        if ($gnFiltre) {
            $criteria['gn'] = $gnFiltre->getId();
        }
        if ($scenariste) {
            $criteria['scenariste'] = $scenariste->getId();
        }
        if ($scenaristeDirect) {
            $criteria['scenariste_direct'] = $scenaristeDirect->getId();
        }
        if ($sansJoueur) {
            $criteria['sans_joueur'] = true;
        }
        if ($vivant) {
            $criteria['vivant'] = 'vivants' === $vivant;
        }
        if (\in_array($bracelet, ['oui', 'non'], true)) {
            $criteria['bracelet'] = 'oui' === $bracelet;
        }
        if ($langue) {
            $criteria['langue'] = $langue->getId();
        }
        if ($origine) {
            $criteria['origine'] = $origine->getId();
        }
        if ($espece) {
            $criteria['espece'] = $espece->getId();
        }

        $repo = $this->entityManager->getRepository(Personnage::class);

        // Tri hors liste (champ calculé comme le statut, ou inconnu) ramené à l'id par getRequestTri
        $personnages = $repo->findList($criteria, $tri, $limit, $offset);

        $paginator = $repo->findPaginatedQuery($personnages, $limit, $this->getRequestPage());

        // récupère les colonnes à afficher
        if (empty($columnKeys)) {
            // on prend l'ordre par défaut
            $columnDefinitions = $this->columnDefinitions;
        } else {
            // on reconstruit le tableau dans l'ordre demandé
            $columnDefinitions = [];
            foreach ($columnKeys as $columnKey) {
                if (!\array_key_exists($columnKey, $this->columnDefinitions)) {
                    continue;
                }

                $columnDefinitions[] = $this->columnDefinitions[$columnKey];
            }
        }

        return array_merge([
            'personnages' => $personnages,
            'paginator' => $paginator,
            'form' => $form->createView(),
            'columnDefinitions' => $columnDefinitions,
            'formPath' => $routeName,
        ]);
    }

    /**
     * Transfert d'un personnage à un autre utilisateur.
     * Deux modes : via une participation au GN actif, ou rattachement direct à un utilisateur.
     */
    #[Route('/{personnage}/transfert', name: 'transfert')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function transfertAction(Request $request, #[MapEntity] Personnage $personnage): RedirectResponse|Response
    {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        // Formulaire 1 : transfert via participation au GN actif
        $formParticipant = $this
            ->createFormBuilder(null, ['attr' => ['id' => 'form-participant']])
            ->add('participant', EntityType::class, [
                'required' => true,
                'multiple' => false,
                'autocomplete' => true,
                'label' => 'Participation active sans personnage',
                'help' => 'Seules les participations au GN en cours ou à venir, sans personnage associé, sont listées.',
                'class' => Participant::class,
                'choice_label' => static fn (Participant $p) => $p->getGn()->getLabel() . ' - ' . ($p->getUser()?->getFullName() ?? $p->getUser()?->getUsername()),
                'query_builder' => static fn (ParticipantRepository $pr) => $pr
                    ->createQueryBuilder('prt')
                    ->select('prt')
                    ->innerJoin('prt.user', 'u')
                    ->innerJoin('prt.gn', 'gn')
                    ->leftJoin('u.etatCivil', 'ec')
                    ->andWhere('prt.personnage IS NULL')
                    ->andWhere('prt.user IS NOT NULL')
                    ->andWhere('gn.actif = true')
                    ->orderBy('gn.id', 'DESC')
                    ->addOrderBy('ec.nom', 'ASC')
                    ->addOrderBy('ec.prenom_usage', 'ASC'),
            ])
            ->add('transfert_participant', SubmitType::class, [
                'label' => 'Transférer via participation',
                'attr' => ['class' => 'btn btn-primary'],
            ])
            ->getForm();

        // Formulaire 2 : rattachement direct à un utilisateur (sans participation)
        $formUser = $this
            ->createFormBuilder(null, ['attr' => ['id' => 'form-user']])
            ->add('user', EntityType::class, [
                'required' => true,
                'multiple' => false,
                'autocomplete' => true,
                'label' => 'Utilisateur',
                'help' => 'Rattache le personnage à cet utilisateur sans toucher aux participations.',
                'class' => User::class,
                // L'e-mail de contact figure dans le libellé pour que l'autocomplétion le trouve aussi.
                'choice_label' => static fn (User $u) => (
                    $u->getUsername() . ' - ' . $u->getEmail() . (\in_array($u->getEmailContact(), [null, '', $u->getEmail()], true) ? '' : ' (contact : ' . $u->getEmailContact() . ')')
                ),
                'query_builder' => static fn (UserRepository $ur) => $ur->createQueryBuilder('u')->orderBy('u.username', 'ASC'),
            ])
            ->add('transfert_user', SubmitType::class, [
                'label' => 'Rattacher à cet utilisateur',
                'attr' => ['class' => 'btn btn-secondary'],
            ])
            ->getForm();

        $formParticipant->handleRequest($request);
        $formUser->handleRequest($request);

        // Cas 1 : transfert via participation
        if ($formParticipant->isSubmitted() && $formParticipant->isValid()) {
            /** @var Participant $newParticipant participant choisi (champ obligatoire du formulaire) */
            $newParticipant = $formParticipant->getData()['participant'];

            // Libère l'ancien participant si existant
            if ($oldParticipant = $personnage->getLastParticipant()) {
                $oldParticipant->setPersonnageNull();
                if ($oldParticipant->getUser()?->getPersonnage()?->getId() === $personnage->getId()) {
                    $oldParticipant->getUser()?->setPersonnage(null);
                }
                $this->entityManager->persist($oldParticipant);
            }

            // Libère l'ancien personnage du nouveau participant si nécessaire
            if ($newParticipant->getPersonnage()) {
                $oldPersonnage = $newParticipant->getPersonnage();
                $oldPersonnage->removeParticipant($newParticipant);
                $oldPersonnage->setGroupeNull();
            }

            // Rattache au groupe du participant
            if ($newParticipant->getGroupeGn()?->getGroupe()) {
                $personnage->setGroupe($newParticipant->getGroupeGn()->getGroupe());
            }

            $newParticipant->setPersonnage($personnage);
            $newParticipant->getUser()?->setPersonnage($personnage);
            $personnage->addParticipant($newParticipant);
            $personnage->setUser($newParticipant->getUser());

            if ($r = $this->checkPersonnageGroupeLock($personnage, $newParticipant)) {
                return $r;
            }

            $this->entityManager->persist($newParticipant);
            $this->entityManager->persist($personnage);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le personnage a été transféré via la participation.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        // Cas 2 : rattachement direct à un utilisateur
        if ($formUser->isSubmitted() && $formUser->isValid()) {
            $newUser = $formUser->getData()['user'];

            $personnage->setUser($newUser);
            $personnage->setScenariste(null);

            $this->entityManager->persist($personnage);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le personnage a été rattaché à l\'utilisateur ' . $newUser->getUsername() . '.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/transfert.twig', [
            'personnage' => $personnage,
            'formParticipant' => $formParticipant->createView(),
            'formUser' => $formUser->createView(),
        ]);
    }

    #[Route('/{personnage}/releve/delete', name: 'releve.delete', methods: ['POST'])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function releveDeleteAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        ParticipantRepository $participantRepository,
    ): RedirectResponse {
        if (!$this->isCsrfTokenValid('releve_delete_' . $personnage->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide, merci de réessayer.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        $participants = $participantRepository->findBy(['personnageReleve' => $personnage]);

        if ([] === $participants) {
            $this->addFlash('warning', 'Ce personnage n\'est le personnage de relève d\'aucune participation.');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        foreach ($participants as $participant) {
            $participant->setPersonnageReleve(null);
            $this->entityManager->persist($participant);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'Le personnage de relève a été supprimé.');

        return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
    }

    /**
     * Modification du personnage.
     */
    #[Route('/{personnage}/update', name: 'update', requirements: ['personnage' => Requirement::DIGITS])]
    #[IsGranted(Role::USER->value)]
    public function updateAction(Request $request, #[MapEntity] Personnage $personnage): RedirectResponse|Response
    {
        $this->hasAccess($personnage, [Role::SCENARISTE, Role::ORGA]);

        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this->createForm(PersonnageUpdateType::class, $personnage)->add('save', SubmitType::class, [
            'label' => 'Valider les modifications',
            'attr' => [
                'class' => 'btn btn-secondary',
            ],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Personnage $personnage */
            $personnage = $form->getData();

            // enforce to false
            if (!$personnage->isBracelet()) {
                $personnage->setBracelet(false);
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
