<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\FicheRetourGroupe;
use App\Entity\FicheRetourGroupeHistory;
use App\Entity\Gn;
use App\Entity\Groupe;
use App\Entity\GroupeGn;
use App\Entity\GroupeHasIngredient;
use App\Entity\GroupeHasRessource;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\Ressource;
use App\Entity\Territoire;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Form\FicheRetourGroupe\FicheRetourGroupeType;
use App\Form\Groupe\GroupeCompositionType;
use App\Form\Groupe\GroupeDescriptionType;
use App\Form\Groupe\GroupeDocumentType;
use App\Form\Groupe\GroupeEnvelopeType;
use App\Form\Groupe\GroupeIngredientType;
use App\Form\Groupe\GroupeItemType;
use App\Form\Groupe\GroupeRessourceType;
use App\Form\Groupe\GroupeRichesseType;
use App\Form\Groupe\GroupeScenaristeType;
use App\Form\Groupe\GroupeType;
use App\Manager\GroupeManager;
use App\Repository\FicheRetourGroupeHistoryRepository;
use App\Repository\FicheRetourGroupeRepository;
use App\Repository\GroupeAllieRepository;
use App\Repository\GroupeEnemyRepository;
use App\Repository\GroupeRepository;
use App\Repository\IngredientRepository;
use App\Repository\NavireOpusRepository;
use App\Repository\ParticipantRepository;
use App\Repository\RessourceRepository;
use App\Repository\TerritoireRepository;
use App\Security\MultiRolesExpression;
use App\Service\PagerService;
use App\Service\PersonnageRessourceService;
use App\Service\SyntheseEnveloppesJoueurs;
use Symfony\Contracts\Service\Attribute\Required;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;

#[IsGranted('ROLE_USER')]
#[Route('/groupe', name: 'groupe.')]
class GroupeController extends AbstractController
{
    private PersonnageRessourceService $personnageRessourceService;

    /** Injection par mutateur : le constructeur est celui, partagé, d'AbstractController. */
    #[Required]
    public function setPersonnageRessourceService(PersonnageRessourceService $personnageRessourceService): void
    {
        $this->personnageRessourceService = $personnageRessourceService;
    }

    private const array ONGLETS = ['detail', 'membres', 'domaine', 'fiche_retour', 'backgrounds', 'debriefings', 'enveloppe'];

    /**
     * Ajout d'un groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/add', name: 'add')]
    public function addAction(Request $request): RedirectResponse|Response
    {
        return $this->handleCreateOrUpdate($request, new Groupe(), GroupeType::class);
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
        $routes['root'] = 'groupe.';

        return parent::handleCreateOrUpdate(
            request: $request,
            entity: $entity,
            formClass: $formClass,
            breadcrumb: $breadcrumb,
            routes: $routes,
            msg: [
                ...$msg,
                'entity' => $this->translator->trans('groupe'),
                'entity_added' => $this->translator->trans('Le groupe a été ajoutée'),
                'entity_updated' => $this->translator->trans('Le groupe a été mise à jour'),
                'entity_deleted' => $this->translator->trans('Le groupe a été supprimé'),
                'entity_list' => $this->translator->trans('Liste des groupes'),
                'title_add' => $this->translator->trans('Ajouter un groupe'),
                'title_update' => $this->translator->trans('Modifier un groupe'),
            ],
            entityCallback: $entityCallback,
        );
    }

    /**
     * Ajoute un document dans le matériel du groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/documents', name: 'documents')]
    public function adminDocumentAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
    ): RedirectResponse|Response {
        if ($r = $this->checkGroupeLocked($groupe)) {
            return $r;
        }

        $form = $this->createForm(GroupeDocumentType::class, $groupe)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupe = $form->getData();
            $this->entityManager->persist($groupe);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le document a été ajouté au groupe.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->render('groupe/documents.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Modifie les ingredients du groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/ingredients', name: 'ingredients')]
    public function adminIngredientAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
        IngredientRepository $ingredientRepository,
    ): RedirectResponse|Response {
        if ($r = $this->checkGroupeLocked($groupe)) {
            return $r;
        }
        $originalGroupeHasIngredients = new ArrayCollection();

        /*
         *  Crée un tableau contenant les objets GroupeHasIngredient du groupe
         */
        foreach ($groupe->getGroupeHasIngredients() as $groupeHasIngredient) {
            $originalGroupeHasIngredients->add($groupeHasIngredient);
        }

        $form = $this->createForm(GroupeIngredientType::class, $groupe)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupe = $form->getData();

            /*
             * Pour tous les ingredients
             */
            foreach ($groupe->getGroupeHasIngredients() as $groupeHasIngredient) {
                $groupeHasIngredient->setGroupe($groupe);
            }

            /*
             * supprime la relation entre groupeHasIngredient et le groupe
             */
            foreach ($originalGroupeHasIngredients as $groupeHasIngredient) {
                if (false !== $groupe->getGroupeHasIngredients()->contains($groupeHasIngredient)) {
                    continue;
                }

                $this->entityManager->remove($groupeHasIngredient);
            }

            $random = $form->get('random')->getData();

            /*
             *  Gestion des ressources communes alloués au hasard
             */
            if ($random && $random > 0) {
                $ingredients = $ingredientRepository->findAll();
                shuffle($ingredients);
                $needs = new ArrayCollection(\array_slice($ingredients, 0, $random));

                foreach ($needs as $ingredient) {
                    $ghi = new GroupeHasIngredient();
                    $ghi->setIngredient($ingredient);
                    $ghi->setQuantite(1);
                    $ghi->setGroupe($groupe);
                    $this->entityManager->persist($ghi);
                }
            }

            $this->entityManager->persist($groupe);
            $this->entityManager->flush();

            $this->addFlash('success', 'Votre groupe a été sauvegardé.');

            return $this->redirectToRoute('groupe.detail.tab', ['groupe' => $groupe->getId(), 'tab' => 'enveloppe']);
        }

        return $this->render('groupe/ingredient.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Gestion des objets du groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/items', name: 'items')]
    public function adminItemAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
    ): RedirectResponse|Response {
        if ($r = $this->checkGroupeLocked($groupe)) {
            return $r;
        }

        $form = $this->createForm(GroupeItemType::class, $groupe)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupe = $form->getData();
            $this->entityManager->persist($groupe);
            $this->entityManager->flush();

            $this->addFlash('success', 'L\'objet a été ajouté au groupe.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->render('groupe/items.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * AModifie la richesse du groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/richesse', name: 'richesse')]
    public function adminRichesseAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
    ): RedirectResponse|Response {
        if ($r = $this->checkGroupeLocked($groupe)) {
            return $r;
        }

        $form = $this->createForm(GroupeRichesseType::class, $groupe)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupe = $form->getData();
            $this->entityManager->persist($groupe);
            $this->entityManager->flush();

            $this->addFlash('success', 'Votre groupe a été sauvegardé.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->render('groupe/richesse.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Modifier la composition du groupe.
     */
    #[Route('/{groupe}/composition', name: 'composition')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE), message: 'You are not allowed to access to this.')]
    public function compositionAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
    ): RedirectResponse|Response {
        if ($r = $this->checkGroupeLocked($groupe)) {
            return $r;
        }

        $originalGroupeClasses = new ArrayCollection();

        /*
         *  Crée un tableau contenant les objets GroupeClasse du groupe
         */
        foreach ($groupe->getGroupeClasses() as $groupeClasse) {
            $originalGroupeClasses->add($groupeClasse);
        }

        $form = $this->createForm(GroupeCompositionType::class, $groupe)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupe = $form->getData();

            /*
             * Pour toutes les classes du groupe
             */
            foreach ($groupe->getGroupeClasses() as $groupeClasses) {
                $groupeClasses->setGroupe($groupe);
            }

            /*
             *  supprime la relation entre le groupeClasse et le groupe
             */
            foreach ($originalGroupeClasses as $groupeClasse) {
                if (false != $groupe->getGroupeClasses()->contains($groupeClasse)) {
                    continue;
                }

                $this->entityManager->remove($groupeClasse);
            }

            $this->entityManager->persist($groupe);
            $this->entityManager->flush();

            $this->addFlash('success', 'La composition du groupe a été sauvegardé.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->render('groupe/composition.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    #[IsGranted('ROLE_SCENARISTE')]
    #[Route(
        '/{groupe}/delete',
        name: 'delete',
        requirements: ['groupe' => Requirement::DIGITS],
        methods: [
            'DELETE',
            'GET',
            'POST',
        ],
    )]
    public function deleteAction(#[MapEntity] Groupe $groupe): RedirectResponse|Response
    {
        if (!$groupe->getGroupeGns()->isEmpty()) {
            $this->addFlash('error', 'Ce groupe a participé à au moins un GN et ne peut pas être supprimé.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->genericDelete($groupe, 'Supprimer un groupe', 'Le groupe a été supprimé', 'groupe.list', [
            ['route' => $this->generateUrl('groupe.list'), 'name' => 'Liste des groupes'],
            [
                'route' => $this->generateUrl('groupe.detail', ['groupe' => $groupe->getId()]),
                'groupe' => $groupe->getId(),
                'name' => $groupe->getNom(),
                'content' => $groupe->getDescription(),
            ],
            ['name' => 'Supprimer un groupe'],
        ]);
    }

    /**
     * Modification de la description du groupe.
     */
    #[Route('/{groupe}/description', name: 'description')]
    #[IsGranted('ROLE_SCENARISTE')]
    public function descriptionAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
    ): RedirectResponse|Response {
        $form = $this->createForm(GroupeDescriptionType::class, $groupe)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupe = $form->getData();
            $this->entityManager->persist($groupe);
            $this->entityManager->flush();

            $this->addFlash('success', 'La description du groupe a été sauvegardé.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->render('groupe/description.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Export CSV des membres d'une session du groupe (?groupeGn= ou ?gn=, par défaut la dernière session).
     * Réservé aux scénaristes et organisateurs : le fichier contient des croyances et le statut « sensible » des personnages.
     * Pas d'adresse, de téléphone ni de données de santé : seulement ce que l'issue demande.
     */
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA), message: 'You are not allowed to access to this.')]
    #[Route('/{groupe}/membres/export', name: 'membres.export', requirements: ['groupe' => '\d+'], methods: ['GET'])]
    public function exportMembresAction(
        #[MapEntity]
        Groupe $groupe,
        ParticipantRepository $participantRepository,
    ): Response {
        $session = $this->sessionDemandee($groupe) ?? $groupe->getNextSession();
        if (!$session instanceof GroupeGn) {
            throw $this->createNotFoundException('Ce groupe n\'a aucune session.');
        }

        $titre = 'eveoniris_groupe_' . $groupe->getId() . '_membres_gn_' . $session->getGn()?->getId() . '_' . date('Ymd');
        $participants = $participantRepository->findPourExportMembres($session);

        return $this->sendCsv(
            title: $titre,
            header: [
                'participant',
                'nom',
                'prenom',
                'email',
                'chef_de_groupe',
                'sur_lh_depuis_gn',
                'personnage_id',
                'personnage',
                'classe',
                'croyances',
                'sensible',
            ],
            dataProvider: array_map(static function (Participant $participant) use ($session): array {
                $user = $participant->getUser();
                $personnage = $participant->getPersonnage();
                $croyances = [];
                if ($personnage instanceof Personnage) {
                    foreach ($personnage->getPersonnagesReligions() as $croyance) {
                        $croyances[] = $croyance->getReligion()->getLabel() . ' (' . $croyance->getReligionLevel()->getLabel() . ')';
                    }
                }

                return array_map(self::neutraliserFormule(...), [
                    $participant->getId(),
                    $user?->getEtatCivil()?->getNom() ?? '',
                    $user?->getEtatCivil()?->getPrenom() ?? '',
                    $user?->getEmail(),
                    $session->isResponsable($participant) ? 'oui' : 'non',
                    self::premierGn($personnage),
                    $personnage?->getId() ?? '',
                    $personnage?->getNom() ?? '',
                    $personnage?->getClasse()->getLabel() ?? '',
                    implode(' | ', $croyances),
                    $personnage instanceof Personnage ? ($personnage->isSensible() ? 'oui' : 'non') : '',
                ]);
            }, $participants),
        );
    }

    /** Date de début du premier GN auquel le personnage a participé (vide sans participation). */
    private static function premierGn(?Personnage $personnage): string
    {
        $premier = null;
        foreach ($personnage?->getParticipants() ?? [] as $participation) {
            $debut = $participation->getGn()->getDateDebut();
            if ($debut instanceof \DateTimeInterface && (null === $premier || $debut < $premier)) {
                $premier = $debut;
            }
        }

        return $premier?->format('Y-m-d') ?? '';
    }

    /** Une cellule qui commence par = + - @ serait exécutée comme formule par Excel : on la préfixe d'une apostrophe. */
    private static function neutraliserFormule(mixed $valeur): string
    {
        $texte = \is_scalar($valeur) ? (string) $valeur : '';

        return '' !== $texte && \in_array($texte[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $texte : $texte;
    }

    #[Route('/{groupe}/description-membres', name: 'description.membres')]
    #[IsGranted('ROLE_USER')]
    public function descriptionMembresAction(Request $request, #[MapEntity] Groupe $groupe): RedirectResponse|Response
    {
        $this->checkHasAccess([Role::ORGA, Role::SCENARISTE], fn () => $this->groupeService->isUserIsGroupeResponsable($groupe));

        $form = $this->createForm(GroupeDescriptionType::class, $groupe)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupe = $form->getData();
            $this->entityManager->persist($groupe);
            $this->entityManager->flush();

            $this->addFlash('success', 'La description du groupe a été sauvegardé.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->render('groupe/description.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Visualisation des liens entre groupes.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/diplomatie', name: 'diplomatie')]
    public function diplomatieAction(GroupeRepository $groupeRepository): Response
    {
        return $this->render('diplomatie.twig', [
            'groupes' => $groupeRepository->findBy(['pj' => true], ['nom' => 'ASC']),
        ]);
    }

    /** @param array<int, Role> $roles */
    protected function hasAccess(Groupe $groupe, ?Gn $gn = null, ?GroupeGn $groupeGn = null, array $roles = []): void
    {
        // Résoudre le GroupeGn effectif : URL ou dernier GN de l'user dans ce groupe.
        // Pas de fallback permissif : supprimer le groupeGn de l'URL ne donne pas plus d'accès.
        $effectiveGroupeGn = $groupeGn ?? $this->groupeService->getUserLastGroupeGn($groupe);

        if ($effectiveGroupeGn) {
            $isResponsable = $this->groupeService->isUserIsGroupeGnResponsable($effectiveGroupeGn);
            $isMembre = $isResponsable || $this->groupeService->isUserIsGroupeGnMember($effectiveGroupeGn);
        } else {
            $isResponsable = false;
            $isMembre = false;
        }

        // CAN_READ = accès à la page = a participé à au moins un GN de ce groupe
        $isAnyMembre = $isMembre || $this->groupeService->isUserIsGroupeMember($groupe);

        // TODO check if membre can read secret
        // TODO limit WARGAME to .. WARGAME ... ADD a GROUPE_ROLE
        $this->setCan(self::IS_ADMIN, $this->isGranted(Role::WARGAME->value));
        $this->setCan(self::CAN_MANAGE, $isResponsable);
        $this->setCan(self::CAN_READ_PRIVATE, $isMembre);
        $this->setCan(self::CAN_READ_SECRET, $isResponsable);
        $this->setCan(self::CAN_WRITE, $isResponsable);
        $this->setCan(self::CAN_READ, $isAnyMembre);

        $this->checkHasAccess($roles, fn () => $this->can(self::CAN_READ));
    }

    /**
     * Impression des liens entre groupes.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/diplomatie/print', name: 'diplomatie.print')]
    public function diplomatiePrintAction(
        Request $request,
        GroupeAllieRepository $groupeAllieRepository,
        GroupeEnemyRepository $groupeEnemyRepository,
    ): Response {
        $alliances = $groupeAllieRepository->findByAlliances();
        $demandeAlliances = $groupeAllieRepository->findByDemandeAlliances();

        $guerres = $groupeEnemyRepository->findByWar();
        $demandePaix = $groupeEnemyRepository->findByRequestPeace();

        return $this->render('diplomatiePrint.twig', [
            'alliances' => $alliances,
            'demandeAlliances' => $demandeAlliances,
            'guerres' => $guerres,
            'demandePaix' => $demandePaix,
        ]);
    }

    /**
     * Gestion de l'enveloppe de groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/envelope', name: 'envelope')]
    public function envelopeAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
    ): RedirectResponse|Response {
        $form = $this->createForm(GroupeEnvelopeType::class, $groupe)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupe = $form->getData();
            $this->entityManager->persist($groupe);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le groupe a été sauvegardé.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->render('groupe/envelope.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Liste des groupes.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('', name: 'list')]
    public function listAction(
        Request $request,
        PagerService $pagerService,
        GroupeRepository $groupeRepository,
    ): Response {
        $pagerService->setRequest($request)->setRepository($groupeRepository);

        return $this->render('groupe/list.twig', [
            'pagerService' => $pagerService,
            'paginator' => $groupeRepository->searchPaginated($pagerService, null, true),
        ]);
    }

    /**
     * vérouillage d'un groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/lock', name: 'lock')]
    public function lockAction(#[MapEntity] Groupe $groupe): RedirectResponse
    {
        $groupe->setLock(true);
        $this->entityManager->persist($groupe);
        $this->log(['groupe' => $groupe->getId(), 'nom' => $groupe->getNom()], LogActionType::GROUPE_LOCK);
        $this->entityManager->flush();

        $this->addFlash('success', 'Le groupe est verrouillé. Cela bloque la création et la modification des personnages membres de ce groupe');

        return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
    }

    /**
     * Lier un pays à un groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/pays', name: 'pays')]
    public function paysAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
    ): RedirectResponse|Response {
        if ($r = $this->checkGroupeLocked($groupe)) {
            return $r;
        }

        $form = $this
            ->createFormBuilder()
            ->add('territoire', EntityType::class, [
                'required' => true,
                'class' => Territoire::class,
                'choice_label' => 'nomComplet',
                'label' => 'choisissez le territoire',
                'expanded' => true,
                'query_builder' => static function (TerritoireRepository $er) {
                    $qb = $er->createQueryBuilder('t');
                    $qb->andWhere($qb->expr()->isNull('t.territoire'));
                    $qb->orderBy('t.nom', 'ASC');

                    return $qb;
                },
            ])
            ->add('add', SubmitType::class, ['label' => 'Ajouter le territoire'])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $territoire = $data['territoire'];

            $groupe->setTerritoire($territoire);

            $this->entityManager->persist($groupe);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le groupe est lié au pays');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->render('groupe/pays.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Imprimmer toutes les enveloppes de tous les groupes.
     */

    /** @deprecated:  see GnController* */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/print', name: 'print')]
    public function printAllAction(Request $request, RessourceRepository $ressourceRepository): Response
    {
        $gn = GroupeManager::getGnActif($this->entityManager) ?? throw $this->createNotFoundException('Aucun GN actif.');
        $groupeGns = $gn->getGroupeGns();

        $ressourceRares = new ArrayCollection($ressourceRepository->findRare());
        $ressourceCommunes = new ArrayCollection($ressourceRepository->findCommun());

        /** @var ArrayCollection<int, array{groupe: Groupe, quete: mixed}> $groupes */
        $groupes = new ArrayCollection();
        foreach ($groupeGns as $groupeGn) {
            $groupe = $groupeGn->getGroupe();
            $quete = GroupeManager::generateQuete($groupe, $ressourceCommunes, $ressourceRares);
            $groupes->add([
                'groupe' => $groupe,
                'quete' => $quete,
            ]);
        }

        return $this->render('groupe/printAll.twig', [
            'groupes' => $groupes,
        ]);
    }

    /**
     * Impression background pour les personnages du groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/print/background', name: 'print.background')]
    public function printBackgroundAction(#[MapEntity] Groupe $groupe): Response
    {
        return $this->render('groupe/printBackground.twig', [
            'groupe' => $groupe,
        ]);
    }

    /**
     * Impression matériel pour les personnages du groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/print/materiel', name: 'print.materiel')]
    public function printMaterielAction(#[MapEntity] Groupe $groupe): Response
    {
        // recherche les personnages du prochain GN membre du groupe
        $session = $groupe->getNextSession();
        $participants = $session?->getParticipants() ?? throw $this->createNotFoundException('Aucune session à venir.');

        return $this->render('groupe/printMateriel.twig', [
            'groupe' => $groupe,
            'participants' => $participants,
        ]);
    }

    /**
     * Impression matériel pour le groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/print/materiel/groupe', name: 'print.materiel.groupe')]
    public function printMaterielGroupeAction(
        #[MapEntity]
        Groupe $groupe,
        RessourceRepository $ressourceRepository,
    ): Response {
        // recherche les personnages du prochain GN membre du groupe
        $session = $groupe->getNextSession();
        $participants = $session?->getParticipants();

        $ressourceRares = new ArrayCollection($ressourceRepository->findRare());
        $ressourceCommunes = new ArrayCollection($ressourceRepository->findCommun());
        $quete = GroupeManager::generateQuete($groupe, $ressourceCommunes, $ressourceRares);

        return $this->render('groupe/printMaterielGroupe.twig', [
            'groupe' => $groupe,
            'participants' => $participants,
            'quete' => $quete,
            'session' => $session,
        ]);
    }

    /**
     * Impression fiche de perso pour le groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/print/perso', name: 'print.perso')]
    public function printPersoAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
        RessourceRepository $ressourceRepository,
    ): Response {
        // recherche les personnages du prochains GN membre du groupe
        $session = $groupe->getNextSession();
        $participants = $session?->getParticipants() ?? throw $this->createNotFoundException('Aucune session à venir.');
        /** @var ArrayCollection<int, array{quete: mixed, personnage: Personnage}> $quetes */
        $quetes = new ArrayCollection();

        $ressourceRares = new ArrayCollection($ressourceRepository->findRare());
        $ressourceCommunes = new ArrayCollection($ressourceRepository->findCommun());

        foreach ($participants as $participant) {
            $personnage = $participant->getPersonnage();
            if ($personnage && $personnage->hasCompetence('Commerce')) {
                $niveau = $personnage->getCompetenceNiveau('Commerce');
                if ($niveau >= 2) {
                    $quetes->add([
                        'quete' => GroupeManager::generateQuete($groupe, $ressourceCommunes, $ressourceRares),
                        'personnage' => $personnage,
                    ]);
                }
            }
        }

        return $this->render('groupe/printPerso.twig', [
            'groupe' => $groupe,
            'participants' => $participants,
            'quetes' => $quetes,
        ]);
    }

    /**
     * Générateur de quêtes commerciales.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/quete', name: 'quete')]
    public function queteAction(#[MapEntity] Groupe $groupe, RessourceRepository $ressourceRepository): Response
    {
        $ressourceRares = new ArrayCollection($ressourceRepository->findRare());
        $ressourceCommunes = new ArrayCollection($ressourceRepository->findCommun());
        $quete = GroupeManager::generateQuete($groupe, $ressourceCommunes, $ressourceRares);

        return $this->render('groupe/quete.twig', [
            'groupe' => $groupe,
            'needs' => $quete['needs'],
            'valeur' => $quete['valeur'],
            'cible' => $quete['cible'],
            'recompenses' => $quete['recompenses'],
        ]);
    }

    /**
     * fourni le tableau de quête pour tous les groupes.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/quetes', name: 'quetes')]
    public function quetesAction(
        Request $request,
        SerializerInterface $serializer,
        GroupeRepository $groupeRepository,
        RessourceRepository $ressourceRepository,
    ): Response {
        $groupes = $groupeRepository->findAllOrderByNumero();
        $ressourceRares = new ArrayCollection($ressourceRepository->findRare());
        $ressourceCommunes = new ArrayCollection($ressourceRepository->findCommun());

        /** @var ArrayCollection<int, array{quete: mixed, groupe: Groupe}> $quetes */
        $quetes = new ArrayCollection();
        $stats = [];

        foreach ($groupes as $groupe) {
            $quete = GroupeManager::generateQuete($groupe, $ressourceCommunes, $ressourceRares);
            $quetes->add([
                'quete' => $quete,
                'groupe' => $groupe,
            ]);
            foreach ($quete['needs'] as $ressources) {
                if (isset($stats[$ressources->getLabel()])) {
                    ++$stats[$ressources->getLabel()];
                } else {
                    $stats[$ressources->getLabel()] = 1;
                }
            }
        }

        if ($request->query->get('csv')) {
            $header = [
                'nom',
                'pays',
                'res 1',
                'res 2',
                'res 3',
                'res 4',
                'res 5',
                'res 6',
                'res 7',
                'Départ',
                'Arrivée',
                'recompense 1',
                'recompense 2',
                'recompense 3',
                'recompense 4',
                'recompense 5',
                'description',
            ];

            return $this->csvIso('eveoniris_quetes', $header, static function () use ($quetes): iterable {
                foreach ($quetes as $quete) {
                    $groupe = $quete['groupe'];
                    /** @var array{needs: iterable<int, Ressource>, recompenses: iterable<int, string>} $contenu */
                    $contenu = $quete['quete'];
                    $ressources = [];
                    foreach ($contenu['needs'] as $ressource) {
                        $ressources[] = $ressource->getLabel();
                    }

                    yield [
                        '#' . $groupe->getNumero() . ' ' . $groupe->getNom(),
                        $groupe->getTerritoire()?->getNom(),
                        // Toujours 7 colonnes de ressources, même s'il en manque : les récompenses restent sous leur titre
                        ...array_pad($ressources, length: 7, value: ''),
                        '',
                        '',
                        ...$contenu['recompenses'],
                        '',
                    ];
                }
            });
        }

        return $this->render('groupe/quetes.twig', [
            'quetes' => $quetes,
            'stats' => $stats,
        ]);
    }

    /**
     * Modifie les ressources du groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/ressources', name: 'ressources')]
    public function ressourceAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
        RessourceRepository $ressourceRepository,
    ): RedirectResponse|Response {
        if ($r = $this->checkGroupeLocked($groupe)) {
            return $r;
        }

        $originalGroupeHasRessources = new ArrayCollection();

        /*
         * Crée un tableau contenant les objets GroupeHasRessource du groupe
         */
        foreach ($groupe->getGroupeHasRessources() as $groupeHasRessource) {
            $originalGroupeHasRessources->add($groupeHasRessource);
        }

        $form = $this->createForm(GroupeRessourceType::class, $groupe)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupe = $form->getData();

            /*
             * Pour toutes les ressources du groupe
             */
            foreach ($groupe->getGroupeHasRessources() as $groupeHasRessource) {
                $groupeHasRessource->setGroupe($groupe);
            }

            /*
             *  supprime la relation entre groupeHasRessource et le groupe
             */
            foreach ($originalGroupeHasRessources as $groupeHasRessource) {
                if (false !== $groupe->getGroupeHasRessources()->contains($groupeHasRessource)) {
                    continue;
                }

                $this->entityManager->remove($groupeHasRessource);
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
                    $ghr = new GroupeHasRessource();
                    $ghr->setRessource($ressource);
                    $ghr->setQuantite(1);
                    $ghr->setGroupe($groupe);
                    $this->entityManager->persist($ghr);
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
                    $ghr = new GroupeHasRessource();
                    $ghr->setRessource($ressource);
                    $ghr->setQuantite(1);
                    $ghr->setGroupe($groupe);
                    $this->entityManager->persist($ghr);
                }
            }

            $this->entityManager->persist($groupe);
            $this->entityManager->flush();

            $this->addFlash('success', 'Votre groupe a été sauvegardé.');

            return $this->redirectToRoute('groupe.detail.tab', ['groupe' => $groupe->getId(), 'tab' => 'enveloppe']);
        }

        return $this->render('groupe/ressource.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Synthèse des restaurations prises par les participants du groupe, pour une session (le prochain GN par défaut).
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/restauration', name: 'restauration', methods: ['GET'])]
    public function restaurationAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
        SyntheseEnveloppesJoueurs $synthese,
    ): Response {
        $gn = $this->groupeService->getNextSessionGn();
        $session = $groupe->getGroupeGnById($request->query->getInt('gn')) ?? ($gn instanceof Gn ? $groupe->getSession($gn) : null) ?? $groupe->getNextSession();

        return $this->render('groupe/restauration.twig', [
            'groupe' => $groupe,
            'session' => $session,
            'synthese' => $synthese->restaurations($synthese->participantsDeSession($session)),
        ]);
    }

    /**
     * Choix du scenariste.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/scenariste', name: 'scenariste')]
    public function scenaristeAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
    ): RedirectResponse|Response {
        $form = $this->createForm(GroupeScenaristeType::class, $groupe)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupe = $form->getData();
            $this->entityManager->persist($groupe);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le groupe a été sauvegardé.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->render('groupe/scenariste.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Ajout d'un territoire sous le controle du groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/territoire/add', name: 'territoire.add')]
    public function territoireAddAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
    ): RedirectResponse|Response {
        if ($r = $this->checkGroupeLocked($groupe)) {
            return $r;
        }

        $form = $this
            ->createFormBuilder()
            ->add('territoire', EntityType::class, [
                'required' => true,
                'class' => Territoire::class,
                'choice_label' => static function (Territoire $territoire): string {
                    $parents = array_reverse(array_map(static fn (Territoire $parent): string => $parent->getNom(), $territoire->getAncestors()->toArray()));

                    return ([] === $parents ? '' : implode(' > ', $parents) . ' > ') . $territoire->getNomComplet();
                },
                'label' => 'choisissez le fief',
                'expanded' => true,
                // Seuls les fiefs (territoires finaux) peuvent être possédés : une nation ou une région est une appartenance
                'query_builder' => static function (TerritoireRepository $er) {
                    $qb = $er->createQueryBuilder('t');
                    $qb
                        ->where('t.territoire IS NOT NULL')
                        ->andWhere('NOT EXISTS (SELECT 1 FROM App\Entity\Territoire child WHERE child.territoire = t)')
                        ->orderBy('t.nom', 'ASC');

                    return $qb;
                },
            ])
            ->add('add', SubmitType::class, ['label' => 'Ajouter le territoire'])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $territoire = $data['territoire'];

            $territoire->setGroupe($groupe);

            $this->entityManager->persist($territoire);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le territoire est contrôlé par le groupe');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->render('groupe/addTerritoire.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Retirer un territoire du controle du groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/territoire/{territoire}/remove', name: 'territoire.remove')]
    public function territoireRemoveAction(
        Request $request,
        Groupe $groupe,
        Territoire $territoire,
    ): RedirectResponse|Response {
        if ($r = $this->checkGroupeLocked($groupe)) {
            return $r;
        }

        $form = $this->createFormBuilder()->add('remove', SubmitType::class, [
            'label' => 'Retirer le territoire',
        ])->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $territoire->setGroupeNull();

            $this->entityManager->persist($territoire);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le territoire n\'est plus controlé par le groupe');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        return $this->render('groupe/removeTerritoire.twig', [
            'groupe' => $groupe,
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    /**
     * devérouillage d'un groupe.
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/unlock', name: 'unlock')]
    public function unlockAction(#[MapEntity] Groupe $groupe): RedirectResponse
    {
        // Un verrouillage strict ne se lève que par un admin
        if ($groupe->isLockStrict() && !$this->isGranted(Role::ADMIN->value)) {
            $this->addFlash('error', 'Le verrouillage est strict : seuls les admins peuvent déverrouiller ce groupe.');

            return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
        }

        $groupe->setLock(false);
        $groupe->setLockStrict(false);
        $this->entityManager->persist($groupe);
        $this->log(['groupe' => $groupe->getId(), 'nom' => $groupe->getNom()], LogActionType::GROUPE_UNLOCK);
        $this->entityManager->flush();

        $this->addFlash('success', 'Le groupe est dévérouillé');

        return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
    }

    private function estEncoreUtilise(Groupe $groupe): bool
    {
        $liens = [
            $groupe->getGroupeGns(),
            $groupe->getIntrigueHasGroupes(),
            $groupe->getDebriefings(),
            $groupe->getGroupeAllieRelatedByGroupeIds(),
            $groupe->getGroupeAllieRelatedByGroupeAllieIds(),
            $groupe->getGroupeEnemyRelatedByGroupeIds(),
            $groupe->getGroupeEnemyRelatedByGroupeEnemyIds(),
            $groupe->getGroupeBonus(),
        ];

        foreach ($liens as $lien) {
            if (!$lien->isEmpty()) {
                return true;
            }
        }

        return false;
    }

    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/update/{groupe}', name: 'update')]
    public function updateAction(Request $request, #[MapEntity] Groupe $groupe): RedirectResponse|Response
    {
        if ($r = $this->checkGroupeLocked($groupe)) {
            return $r;
        }

        $originalGroupeClasses = new ArrayCollection();
        $originalTerritoires = new ArrayCollection();

        /*
         * Créer un tableau contenant les objets GroupeClasse du groupe
         */
        foreach ($groupe->getGroupeClasses() as $groupeClasse) {
            $originalGroupeClasses->add($groupeClasse);
        }

        /*
         * Crée un tableau contenant les territoires que ce groupe posséde
         */
        foreach ($groupe->getTerritoires() as $territoire) {
            $originalTerritoires->add($territoire);
        }

        $form = $this->createForm(GroupeType::class, $groupe)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ])->add('delete', SubmitType::class, ['label' => 'Supprimer']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupe = $form->getData();

            /*
             * Pour toutes les classes du groupe
             */
            foreach ($groupe->getGroupeClasses() as $groupeClasses) {
                $groupeClasses->setGroupe($groupe);
            }

            /*
             * supprime la relation entre le groupeClasse et le groupe
             */
            foreach ($originalGroupeClasses as $groupeClasse) {
                if (false != $groupe->getGroupeClasses()->contains($groupeClasse)) {
                    continue;
                }

                $this->entityManager->remove($groupeClasse);
            }

            /*
             * Pour tous les territoires du groupe
             */
            foreach ($groupe->getTerritoires() as $territoire) {
                $territoire->setGroupe($groupe);
            }

            foreach ($originalTerritoires as $territoire) {
                if (false != $groupe->getTerritoires()->contains($territoire)) {
                    continue;
                }

                $territoire->setGroupe(null);
            }

            /*
             * Si l'utilisateur a cliqué sur "update", on met à jour le groupe
             * Si l'utilisateur a cliqué sur "delete", on supprime le groupe
             */
            if ($form->get('update') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('update')->isClicked()) {
                $this->entityManager->persist($groupe);
                $this->entityManager->flush();
                $this->addFlash('success', 'Le groupe a été mis à jour.');

                return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()]);
            } elseif ($form->get('delete') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('delete')->isClicked()) {
                // Un groupe qui a un historique ou des liens de jeu n'est pas supprimé : rien n'est effacé à sa place.
                if ($this->estEncoreUtilise($groupe)) {
                    $this->addFlash('error', 'Ce groupe est encore utilisé (GN, intrigue, débriefing, allié, ennemi ou bonus) : il ne peut pas être supprimé.');

                    return $this->redirectToRoute('groupe.detail', ['groupe' => $groupe->getId()], 303);
                }

                // supprime le lien entre les personnages et le groupe
                foreach ($groupe->getPersonnages() as $personnage) {
                    $personnage->setGroupe(null);
                    $this->entityManager->persist($personnage);
                }
                // supprime la relation entre le groupeClasse et le groupe
                foreach ($groupe->getGroupeClasses() as $groupeClasse) {
                    $this->entityManager->remove($groupeClasse);
                }
                // supprime la relation entre les territoires et le groupe
                foreach ($groupe->getTerritoires() as $territoire) {
                    $territoire->setGroupe(null);
                    $this->entityManager->persist($territoire);
                }
                // supprime la relation entre un background et le groupe
                foreach ($groupe->getBackgrounds() as $background) {
                    $this->entityManager->remove($background);
                }
                $this->entityManager->remove($groupe);
                $this->entityManager->flush();
                $this->addFlash('success', 'Le groupe a été supprimé.');

                return $this->redirectToRoute('groupe.list');
            }
        }

        return $this->render('groupe/update.twig', [
            'groupe' => $groupe,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Édition de la fiche retour de jeu d'un groupe pour une session GN.
     */
    #[Route('/{groupe}/detail/fiche-retour/gn/{gn}/groupeGn/{groupeGn}/edit', name: 'fiche_retour.edit')]
    #[IsGranted('ROLE_WARGAME')]
    public function ficheRetourEditAction(
        Request $request,
        #[MapEntity]
        Groupe $groupe,
        #[MapEntity]
        Gn $gn,
        #[MapEntity]
        GroupeGn $groupeGn,
        FicheRetourGroupeRepository $ficheRetourGroupeRepository,
    ): RedirectResponse|Response {
        $fiche = $ficheRetourGroupeRepository->findOneBy(['groupeGn' => $groupeGn]);
        $isNew = null === $fiche;

        if ($isNew) {
            $fiche = new FicheRetourGroupe();
            $fiche->setGroupeGn($groupeGn);
        }

        $form = $this->createForm(FicheRetourGroupeType::class, $fiche, ['is_new' => $isNew])->add('save', SubmitType::class, ['label' => 'Enregistrer']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var \App\Entity\User $user */
            $user = $this->getUser();
            $dataBefore = $isNew ? null : $fiche->toArray();

            if ($isNew) {
                $fiche->setCreatedBy($user);
            }

            $fiche->setUpdatedBy($user);
            $fiche->setUpdatedAt(new DateTime());
            $this->entityManager->persist($fiche);

            $motifType = $isNew
                ? FicheRetourGroupeHistory::ACTION_CREATE
                : $form->get('motif_type')->getData() ?? FicheRetourGroupeHistory::ACTION_CORRECTION;

            $history = new FicheRetourGroupeHistory();
            $history->setFicheRetourGroupe($fiche);
            $history->setUser($user);
            $history->setActionType($motifType);
            $history->setMotifType($motifType);
            $history->setMotif($isNew ? null : $form->get('motif')->getData());
            $history->setDataBefore($dataBefore);
            $history->setDataAfter($fiche->toArray());
            $this->entityManager->persist($history);

            $this->entityManager->flush();

            $this->addFlash('success', 'La fiche retour a été enregistrée.');

            return $this->redirectToRoute('groupe.detail.groupeGn', [
                'groupe' => $groupe->getId(),
                'tab' => 'fiche_retour',
                'gn' => $gn->getId(),
                'groupeGn' => $groupeGn->getId(),
            ]);
        }

        return $this->render('groupeGn/fiche_retour_edit.twig', [
            'groupe' => $groupe,
            'gn' => $gn,
            'groupeGn' => $groupeGn,
            'fiche' => $fiche,
            'form' => $form->createView(),
            'is_new' => $isNew,
        ]);
    }

    /**
     * Historique des modifications de la fiche retour.
     */
    #[Route('/{groupe}/detail/fiche-retour/gn/{gn}/groupeGn/{groupeGn}/history', name: 'fiche_retour.history')]
    #[IsGranted('ROLE_WARGAME')]
    public function ficheRetourHistoryAction(
        #[MapEntity]
        Groupe $groupe,
        #[MapEntity]
        Gn $gn,
        #[MapEntity]
        GroupeGn $groupeGn,
        FicheRetourGroupeRepository $ficheRepo,
        FicheRetourGroupeHistoryRepository $historyRepo,
    ): Response {
        $fiche = $ficheRepo->findByGroupeGn($groupeGn);
        $histories = $fiche ? $historyRepo->findByFiche($fiche) : [];
        $initialState = $fiche ? $historyRepo->findInitialState($fiche) : null;

        return $this->render('groupeGn/fiche_retour_history.twig', [
            'groupe' => $groupe,
            'gn' => $gn,
            'groupeGn' => $groupeGn,
            'fiche' => $fiche,
            'histories' => $histories,
            'initialState' => $initialState,
        ]);
    }

    /**
     * Affiche le détail d'un groupe.
     */
    #[Route('/{groupe}', name: 'detail', requirements: ['groupe' => '\d+'])]
    #[Route('/{groupe}/detail/{tab}', name: 'detail.tab', requirements: ['groupe' => '\d+'])]
    #[Route('/{groupe}/gn/{gn}', name: 'detail.gn', requirements: ['groupe' => '\d+'])] // TODO ne va pas pour la liste rejoindre groupe
    #[Route('/{groupe}/gn/{gn}/{groupeGn}', name: 'groupeGn', requirements: ['groupe' => '\d+'])]
    #[Route('/{groupe}/detail/{tab}/gn/{gn}/groupeGn/{groupeGn}', name: 'detail.groupeGn', requirements: ['groupe' => '\d+'])]
    public function detailAction(
        #[MapEntity]
        ?Groupe $groupe,
        SyntheseEnveloppesJoueurs $synthese,
        NavireOpusRepository $navireOpusRepository,
        #[MapEntity]
        ?Gn $gn = null,
        #[MapEntity]
        ?GroupeGn $groupeGn = null,
        string $tab = 'detail',
    ): RedirectResponse|Response {
        /*
         * Si le groupe existe, on affiche son détail
         * Sinon on envoie une erreur
         */
        if (!$groupe) {
            $this->addFlash('error', 'Le groupe n\'a pas été trouvé.');

            return $this->redirectToRoute('groupe.list');
        }

        // Les autres gabarits du dossier (impressions, morceaux de page) ne sont pas des onglets
        if (!\in_array($tab, self::ONGLETS, strict: true)) {
            $tab = 'detail';
        }

        // La session fait les droits : celle d'un autre groupe n'en donne aucun ici
        if ($groupeGn && $groupeGn->getGroupe() !== $groupe) {
            throw $this->createNotFoundException();
        }

        // L'onglet des membres choisit sa session dans l'adresse (?gn= ou ?groupeGn=) : les droits sont ceux de cette session
        $sessionMembres = $groupeGn ?? $this->sessionDemandee($groupe);
        $this->hasAccess($groupe, $gn, 'membres' === $tab ? $sessionMembres : $groupeGn, [Role::WARGAME]);

        $voitEnveloppe = $this->voitEnveloppe($groupe);
        if ('enveloppe' === $tab && !$voitEnveloppe) {
            throw $this->createAccessDeniedException();
        }

        if ('domaine' === $tab && $groupeGn && $this->groupeService->isUserSuzerain($groupeGn)) {
            $this->setCan(self::CAN_WRITE, true);
        }

        $templateVars = [
            'groupe' => $groupe,
            'gn' => $gn,
            'groupeGn' => $groupeGn,
            'tab' => $tab,
            'userGroupeGns' => $this->groupeService->getUserGroupeGns($groupe),
            'sessionMembres' => $sessionMembres,
            'voitEnveloppe' => $voitEnveloppe,
        ];

        // Même session que l'onglet : celle de l'adresse, à défaut celle du GN demandé
        $sessionNavires = $groupeGn ?? (null === $gn ? null : $groupe->getGroupeGn($gn));
        if ('domaine' === $tab && null !== $sessionNavires?->getGn()) {
            $templateVars['navires'] = $navireOpusRepository->findPourOpus($sessionNavires->getGn(), $groupe);
        }

        if ('enveloppe' === $tab) {
            $templateVars = [...$templateVars, ...$this->variablesEnveloppe($groupe, $synthese)];
        }

        return $this->render('groupe/detail.twig', $templateVars);
    }

    /** L'équipe, et les joueurs inscrits avec le groupe sur sa session en cours. */
    private function voitEnveloppe(Groupe $groupe): bool
    {
        if ($this->isGranted(Role::WARGAME->value)) {
            return true;
        }

        $session = $groupe->getNextSession();

        return $session instanceof GroupeGn && true === $session->getGn()?->getActif() && $this->groupeService->isUserIsGroupeGnMember($session);
    }

    /**
     * L'équipe voit toutes les enveloppes et leur cumul ; un joueur voit celle du groupe et la sienne.
     *
     * @return array<string, mixed>
     */
    private function variablesEnveloppe(Groupe $groupe, SyntheseEnveloppesJoueurs $synthese): array
    {
        $participants = $synthese->participantsDeSession($groupe->getNextSession());
        if (!$this->isGranted(Role::WARGAME->value)) {
            $userId = $this->getUser()?->getId();
            $participants = array_values(array_filter($participants, static fn (Participant $p): bool => $p->getUser()?->getId() === $userId));

            return [
                'voitToutesLesEnveloppes' => false,
                'participantsEnveloppe' => $participants,
                'syntheseJoueurs' => $synthese->enveloppes($participants),
            ];
        }

        return [
            'voitToutesLesEnveloppes' => true,
            'participantsEnveloppe' => $participants,
            'syntheseJoueurs' => $synthese->enveloppes($participants),
            'syntheseRessources' => $this->computeSyntheseRessources($groupe),
            'syntheseIngredients' => $this->computeSyntheseIngredients($groupe),
            'syntheseRichesse' => $this->computeSyntheseRichesse($groupe),
        ];
    }

    /** Session du groupe désignée par ?gn= ou, à défaut, par ?groupeGn=. */
    private function sessionDemandee(Groupe $groupe): ?GroupeGn
    {
        $query = $this->requestStack->getCurrentRequest()?->query;
        $gnId = (int) $query?->get('gn');
        if ($gnId) {
            return $groupe->getGroupeGnById($gnId);
        }

        $groupeGnId = (int) $query?->get('groupeGn');

        return $groupe->getGroupeGns()->findFirst(static fn (int $_, GroupeGn $session): bool => $session->getId() === $groupeGnId);
    }

    /**
     * Impression de la synthèse des ressources d'un groupe (version imprimable sans layout).
     */
    #[IsGranted('ROLE_SCENARISTE')]
    #[Route('/{groupe}/synthese-enveloppe', name: 'synthese.enveloppe')]
    public function syntheseEnveloppeAction(
        #[MapEntity]
        Groupe $groupe,
        SyntheseEnveloppesJoueurs $synthese,
    ): Response {
        return $this->render('groupe/synthese_enveloppe_print.twig', [
            'groupes' => [$groupe],
            'syntheseRessources' => [$groupe->getId() => $this->computeSyntheseRessources($groupe)],
            'syntheseIngredients' => [$groupe->getId() => $this->computeSyntheseIngredients($groupe)],
            'syntheseRichesse' => [$groupe->getId() => $this->computeSyntheseRichesse($groupe)],
            'syntheseJoueurs' => [$groupe->getId() => $synthese->enveloppes($synthese->participantsDeSession($groupe->getNextSession()))],
        ]);
    }

    /**
     * Impression des synthèses d'enveloppes de tous les groupes du prochain GN, avec le total des enveloppes joueurs.
     */
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::GESTION), message: 'You are not allowed to access to this.')]
    #[Route('/syntheses-enveloppe', name: 'all.synthese.enveloppe')]
    public function allSyntheseEnveloppeAction(SyntheseEnveloppesJoueurs $synthese): Response
    {
        $gn = $this->groupeService->getNextSessionGn();
        $groupes = [];
        $syntheseRessources = [];
        $syntheseIngredients = [];
        $syntheseRichesse = [];
        $syntheseJoueurs = [];
        $participantsParSession = [];
        foreach ($synthese->participantsDuGn($gn) as $participant) {
            $participantsParSession[(int) $participant->getGroupeGn()?->getId()][] = $participant;
        }

        if ($gn) {
            foreach ($gn->getGroupeGns() as $groupeGn) {
                $groupe = $groupeGn->getGroupe();
                if (!$groupe) {
                    continue;
                }
                $groupes[] = $groupe;
                $id = $groupe->getId();
                $syntheseRessources[$id] = $this->computeSyntheseRessources($groupe);
                $syntheseIngredients[$id] = $this->computeSyntheseIngredients($groupe);
                $syntheseRichesse[$id] = $this->computeSyntheseRichesse($groupe);
                $syntheseJoueurs[$id] = $synthese->enveloppes($participantsParSession[(int) $groupeGn->getId()] ?? []);
            }
        }

        $sansGroupe = $synthese->enveloppes($participantsParSession[0] ?? []);

        return $this->render('groupe/synthese_enveloppe_print.twig', [
            'groupes' => $groupes,
            'syntheseRessources' => $syntheseRessources,
            'syntheseIngredients' => $syntheseIngredients,
            'syntheseRichesse' => $syntheseRichesse,
            'syntheseJoueurs' => $syntheseJoueurs,
            'gn' => $gn,
            'totalJoueurs' => $synthese->total([...array_values($syntheseJoueurs), $sansGroupe]),
            'sansGroupe' => $sansGroupe,
        ]);
    }

    /** @return array<string, int> label => quantite_totale, triés alphabétiquement */
    private function computeSyntheseRessources(Groupe $groupe): array
    {
        return $this->groupeService->computeSyntheseRessources($groupe, $this->personnageRessourceService);
    }

    /** @return array<string, int> label => quantite_totale, triés alphabétiquement */
    private function computeSyntheseIngredients(Groupe $groupe): array
    {
        return $this->groupeService->computeSyntheseIngredients($groupe, $this->personnageRessourceService);
    }

    /** @return array{groupe: int, pj: array<string, int>, total: int} */
    private function computeSyntheseRichesse(Groupe $groupe): array
    {
        return $this->groupeService->computeSyntheseRichesse($groupe, $this->personnageRessourceService);
    }
}
