<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Bonus;
use App\Entity\Chronologie;
use App\Entity\Construction;
use App\Entity\Groupe;
use App\Entity\OrigineBonus;
use App\Entity\Personnage;
use App\Entity\Territoire;
use App\Entity\User;
use App\Enum\BonusPeriode;
use App\Enum\CompetenceFamilyType;
use App\Enum\DocumentType;
use App\Enum\FolderType;
use App\Enum\LevelType;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Form\ChronologieType;
use App\Form\Territoire\FiefType;
use App\Form\Territoire\TerritoireBlasonType;
use App\Form\Territoire\TerritoireCiblesType;
use App\Form\Territoire\TerritoireConstructionType;
use App\Form\Territoire\TerritoireCultureType;
use App\Form\Territoire\TerritoireDeleteType;
use App\Form\Territoire\TerritoireFrontaliersCulturelType;
use App\Form\Territoire\TerritoireIngredientsType;
use App\Form\Territoire\TerritoireLangueType;
use App\Form\Territoire\TerritoireLoiType;
use App\Form\Territoire\TerritoireSanctuaireReligionType;
use App\Form\Territoire\TerritoireStatutType;
use App\Form\Territoire\TerritoireStrategieType;
use App\Form\Territoire\TerritoireType;
use App\Repository\BonusRepository;
use App\Repository\GroupeRepository;
use App\Repository\TerritoireRepository;
use App\Security\MultiRolesExpression;
use App\Security\Voter\TerritoireVoter;
use App\Service\GeoJson;
use App\Service\OrderBy;
use App\Service\PagerService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(Role::USER->value)]
class TerritoireController extends AbstractController
{
    /**
     * Modifier les listes de cibles pour les quêtes commerciales.
     */
    // #[IsGranted('ROLE_ADMIN', message: 'You are not allowed to access to this.')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::COHERENCE))]
    #[Route('/territoire/add', name: 'territoire.add')]
    public function addAction(Request $request): RedirectResponse|Response
    {
        $territoire = new Territoire();

        $form = $this->createForm(TerritoireType::class, $territoire)->add('save', SubmitType::class, [
            'label' => 'Sauvegarder',
        ])->add('save_continue', SubmitType::class, ['label' => 'Sauvegarder & continuer']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $territoire = $form->getData();

            $this->entityManager->persist($territoire);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le territoire a été ajouté.');

            if ($form->get('save') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save')->isClicked()) {
                return $this->redirectToRoute('territoire.list', [], 303);
            }
            if ($form->get('save_continue') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save_continue')->isClicked()) {
                return $this->redirectToRoute('territoire.add', [], 303);
            }
        }

        return $this->render('territoire/add.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Récupération de l'image du blason d'un territoire.
     */
    #[Route('/territoire/{territoire}/blason', name: 'territoire.blason', methods: ['GET'])]
    public function blasonAction(#[MapEntity] Territoire $territoire): Response
    {
        $projectDir = $this->fileUploader->getProjectDirectory();
        $paths = [
            __DIR__ . '/../../assets/img/blasons/',
            $projectDir . FolderType::Photos->value . DocumentType::Blason->value . '/',
        ];

        $found = false;
        foreach ($paths as $path) {
            $filename = $path . $territoire->getBlason();

            if (file_exists($filename)) {
                $found = true;
                break;
            }
        }

        if (!$found) {
            return $this->sendNoImageAvailable($filename);
        }

        $response = new Response((string) file_get_contents($filename));
        $response->headers->set('Content-Type', 'image/png');

        return $response;
    }

    /**
     * Ajoute une construction dans un territoire.
     */
    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/constructionAdd', name: 'territoire.constructionAdd')]
    public function constructionAddAction(
        Request $request,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $form = $this->createForm(TerritoireConstructionType::class, $territoire)->add('save', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $territoire = $form->getData();

            // $territoire->addConstruction($data['constructions']);
            $this->entityManager->persist($territoire);
            $this->entityManager->flush();

            $this->addFlash('success', 'La construction a été ajoutée.');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        $isMappingInitiated = false;
        // Visible des cartographes initiés (pour les merveilles
        /** @var User $user */
        $user = $this->getUser();
        /** @var Personnage $personnage */
        foreach ($user->getPersonnages() as $personnage) {
            if (!$personnage->hasCompetenceLevel(CompetenceFamilyType::MAPPING, LevelType::INITIATED)) {
                continue;
            }

            $isMappingInitiated = true;
        }

        return $this->render('territoire/addConstruction.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
            'isMappingInitiated' => $isMappingInitiated,
        ]);
    }

    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/sanctuaireReligionEdit', name: 'territoire.sanctuaireReligionEdit')]
    public function sanctuaireReligionEditAction(
        Request $request,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $form = $this->createForm(TerritoireSanctuaireReligionType::class, $territoire)->add('save', SubmitType::class, ['label' => 'Sauvegarder']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($territoire);
            $this->entityManager->flush();
            $this->addFlash('success', 'La religion du sanctuaire a été mise à jour.');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/editSanctuaireReligion.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Retire une construction d'un territoire.
     */
    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/constructionRemove/{construction}', name: 'territoire.constructionRemove')]
    public function constructionRemoveAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Territoire $territoire,
        #[MapEntity]
        Construction $construction,
    ): RedirectResponse|Response {
        $form = $this->createFormBuilder($territoire)->add('save', SubmitType::class, [
            'label' => 'Retirer la construction',
        ])->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            $territoire->removeConstruction($construction);
            $entityManager->persist($territoire);
            $entityManager->flush();

            $this->addFlash('success', 'La construction a été retirée.');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/removeConstruction.twig', [
            'territoire' => $territoire,
            'construction' => $construction,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Supression d'un territoire.
     */
    #[Route('/territoire/{territoire}/delete', name: 'territoire.delete')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::COHERENCE))]
    public function deleteAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $form = $this->createForm(TerritoireDeleteType::class, $territoire)->add('delete', SubmitType::class, [
            'label' => 'Supprimer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $territoire = $form->getData();

            foreach ($territoire->getPersonnages() as $personnage) {
                $personnage->setTerritoire(null);
                $entityManager->persist($personnage);
            }

            foreach ($territoire->getGroupes() as $groupe) {
                $groupe->removeTerritoire($territoire);
                $entityManager->persist($groupe);
            }

            if ($territoire->getGroupe()) {
                $groupe = $territoire->getGroupe();
                $groupe->setTerritoire(null);
                $entityManager->persist($groupe);
            }

            $entityManager->remove($territoire);
            $entityManager->flush();
            $this->addFlash('success', 'Le territoire a été supprimé.');

            return $this->redirectToRoute('territoire.list', [], 303);
        }

        return $this->render('territoire/delete.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Detail d'un territoire pour les joueurs.
     */
    #[Route('/territoire/{territoire}', name: 'territoire.detail', requirements: ['territoire' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::USER))]
    public function detailAction(#[MapEntity] Territoire $territoire): Response
    {
        $this->hasAccess(null, [Role::ORGA, Role::COHERENCE, Role::SCENARISTE, Role::CARTOGRAPHE]);

        return $this->render('territoire/detail.twig', ['territoire' => $territoire]);
    }

    /**
     * Ajoute un événement à un territoire.
     */
    // TODO
    /** @param array<int, Role> $roles */
    protected function hasAccess(?Territoire $territoire = null, array $roles = []): void
    {
        $isMembreOrLeadOfGroupeOwner = false;
        if ($groupe = $territoire?->getGroupe()) {
            $isMembreOrLeadOfGroupeOwner = $this->groupeService->isUserIsGroupeMember($groupe) || $this->groupeService->isUserIsGroupeResponsable($groupe);
        }

        // Visible des cartographes initiés (pour les merveilles)
        $isMappingInitiated = $this->getPersonnage()?->hasCompetenceLevel(CompetenceFamilyType::MAPPING, LevelType::INITIATED);

        $canSeeDetail = false;
        foreach ($territoire?->getGroupe()?->getPersonnages() ?? [] as $personnage) {
            if ($personnage->getUser()?->getId() !== $this->getUser()?->getId()) {
                continue;
            }

            $canSeeDetail = true;
        }

        // Écriture réservée à l'orga et à la cohérence ; le cartographe lit le détail complet
        $isCartographe = $this->isGranted(Role::CARTOGRAPHE->value);
        $this->setCan(self::IS_ADMIN, $this->hasRoles([Role::ORGA, Role::COHERENCE]));
        $this->setCan(self::CAN_MANAGE, false); // not used?
        $this->setCan(self::CAN_READ_PRIVATE, $isMembreOrLeadOfGroupeOwner || $canSeeDetail || $isCartographe);
        $this->setCan(self::CAN_READ_SECRET, $isMappingInitiated || $isCartographe);
        $this->setCan(self::CAN_WRITE, false); // not used?
        $this->setCan(self::CAN_READ, $this->isGranted(Role::USER->value)); // public page

        $this->checkHasAccess($roles, fn () => $this->can(self::CAN_READ));
    }

    #[Route('/territoire/{territoire}/eventAdd', name: 'territoire.eventAdd')]
    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    public function eventAddAction(Request $request, #[MapEntity] Territoire $territoire): RedirectResponse|Response
    {
        $event = (new Chronologie())->setTerritoire($territoire);

        $form = $this->createForm(ChronologieType::class, $event, ['territoireId' => $territoire->getId()])->add('add', SubmitType::class, [
            'label' => 'Ajouter',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $event = $form->getData();

            $this->entityManager->persist($event);
            $this->entityManager->flush();
            $this->addFlash('success', 'L\'evenement a été ajouté.');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/addEvent.twig', [
            'territoire' => $territoire,
            'event' => $event,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Met à jour un événement.
     */
    #[Route('/territoire/{territoire}/eventUpdate', name: 'territoire.eventUpdate')]
    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    public function eventUpdateAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $event = $entityManager->getRepository(Chronologie::class)->find($request->query->getInt('event'));
        // L'accès est vérifié sur le territoire : l'évènement doit être le sien.
        if (!$event || $event->getTerritoire() !== $territoire) {
            throw $this->createNotFoundException('Évènement introuvable pour ce territoire.');
        }

        $form = $this->createForm(ChronologieType::class, $event, ['territoireId' => $territoire->getId()])->add('update', SubmitType::class, [
            'label' => 'Mettre à jour',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $event = $form->getData();

            $entityManager->persist($event);
            $entityManager->flush();
            $this->addFlash('success', 'L\'evenement a été modifié.');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/updateEvent.twig', [
            'territoire' => $territoire,
            'event' => $event,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Liste des fiefs.
     */
    #[Route('/territoire/fief', name: 'territoire.fief')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::COHERENCE, Role::SCENARISTE, Role::CARTOGRAPHE))]
    public function fiefAction(
        Request $request,
        GroupeRepository $groupeRepository,
        TerritoireRepository $territoireRepository,
    ): Response {
        $tri = $this->getRequestTri([...$this->entityManager->getClassMetadata(Territoire::class)->getFieldNames(), 'tgr.nom']);
        $limit = $this->getRequestLimit(50);
        $offset = ($this->getRequestPage() - 1) * $limit;
        $criteria = [];

        $formData = $request->query->all('personnageFind');
        $pays = isset($formData['pays']) ? $this->entityManager->find(Territoire::class, $formData['pays']) : null;
        $province = isset($formData['provinces'])
            ? $this->entityManager->find(Territoire::class, $formData['provinces'])
            : null;
        $groupe = isset($formData['groupe']) ? $this->entityManager->find(Groupe::class, $formData['groupe']) : null;
        $optionalParameters = '';

        $listeGroupes = $groupeRepository->findBy([], ['nom' => 'ASC']);
        $listePays = $territoireRepository->findRoot();
        $listeProvinces = $territoireRepository->findProvinces();

        $form = $this->createForm(
            FiefType::class,
            ['type' => ''],
            [
                'data' => [
                    'pays' => $pays,
                    'province' => $province,
                    'groupe' => $groupe,
                ],
                'listeGroupes' => $listeGroupes,
                'listePays' => $listePays,
                'listeProvinces' => $listeProvinces,
                'method' => 'get',
                'csrf_protection' => false,
            ],
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $type = $data['type'];
            $value = $data['value'];
            $pays = $data['pays'] ?? null;
            $province = $data['province'] ?? null;
            $groupe = $data['groupe'] ?? null;

            if ($value) {
                switch ($type) {
                    case 'idFief':
                        $criteria['t.id'] = $value;
                        break;
                    case 'nomFief':
                        $criteria['t.nom'] = $value;
                        break;
                    default:
                        $criteria['t.id'] = $value;
                        $criteria['t.nom'] = $value;
                        break;
                }
            }
        }

        if ($groupe) {
            $criteria['tgr.id'] = $groupe->getId();
            $optionalParameters .= '&fief[groupe]=' . $groupe->getId();
        }

        if ($pays) {
            $criteria['tp.id'] = $pays->getId();
            $optionalParameters .= '&fief[pays]=' . $pays->getId();
        }

        if ($province) {
            $criteria['tpr.id'] = $province->getId();
            $optionalParameters .= '&fief[province]=' . $province->getId();
        }

        $fiefs = $territoireRepository->findFiefsList($limit, $offset, $criteria, $tri);

        $paginator = $territoireRepository->findPaginatedQuery($fiefs, $limit, $this->getRequestPage());

        $isAdmin = $this->hasRoles([Role::ORGA, Role::COHERENCE]);

        return $this->render('territoire/fief.twig', [
            'fiefs' => $fiefs,
            'form' => $form->createView(),
            'paginator' => $paginator,
            'isAdmin' => $isAdmin,
            'optionalParameters' => $optionalParameters,
        ]);
    }

    /**
     * Liste des territoires.
     */
    #[Route('/territoire', name: 'territoire.list')]
    public function listAction(PagerService $pagerService, TerritoireRepository $territoireRepository): Response
    {
        $pagerService->setRepository($territoireRepository);

        $alias = $territoireRepository->getAlias();
        $pagerService->setDefaultOrdersBy([$alias . '.nom' => OrderBy::ASC]);

        // Got only main territory
        $queryBuilder = $territoireRepository->root($territoireRepository->createQueryBuilder($alias), true);

        $isAdmin = $this->hasRoles([Role::ORGA, Role::COHERENCE]);

        return $this->render('territoire/list.twig', [
            'paginator' => $territoireRepository->searchPaginated($pagerService, $queryBuilder),
            'isAdmin' => $isAdmin,
            // Consultation (impression, quêtes, nobles) ouverte aussi au cartographe
            'peutConsulter' => $isAdmin || $this->isGranted(Role::CARTOGRAPHE->value),
            'pagerService' => $pagerService,
        ]);
    }

    /**
     * Liste des pays avec le nombre de noble.
     */
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::COHERENCE, Role::CARTOGRAPHE))]
    #[Route('/territoire/noble', name: 'territoire.noble')]
    public function nobleAction(Request $request, TerritoireRepository $territoireRepository): Response
    {
        $territoires = $territoireRepository->findRoot();

        return $this->render('territoire/noble.twig', ['territoires' => $territoires]);
    }

    /**
     * Impression des territoires.
     */
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::COHERENCE, Role::CARTOGRAPHE))]
    #[Route('/territoire/print', name: 'territoire.print')]
    public function printAction(Request $request, TerritoireRepository $territoireRepository): Response
    {
        $territoires = $territoireRepository->findFiefs();

        return $this->render('territoire/print.twig', ['territoires' => $territoires]);
    }

    /**
     * Liste des fiefs pour les quêtes.
     */
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::COHERENCE, Role::CARTOGRAPHE))]
    #[Route('/territoire/quete', name: 'territoire.quete')]
    public function queteAction(Request $request, TerritoireRepository $territoireRepository): Response
    {
        $territoires = $territoireRepository->findFiefs();

        return $this->render('territoire/quete.twig', ['territoires' => $territoires]);
    }

    /**
     * Page de gestion des fiefs frontaliers culturels d'un territoire.
     */
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::COHERENCE))]
    #[Route('/territoire/{territoire}/frontaliers-culturels', name: 'territoire.frontaliersCulturels', requirements: ['territoire' => Requirement::DIGITS])]
    public function updateFrontaliersCulturelAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $canEdit = $this->isGranted(Role::ADMIN->value);

        $form = $this->createForm(TerritoireFrontaliersCulturelType::class, $territoire, [
            'disabled' => !$canEdit,
        ])->add('update', SubmitType::class, ['label' => 'Sauvegarder', 'attr' => ['class' => 'btn btn-secondary']]);

        $form->handleRequest($request);

        if ($canEdit && $form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($territoire);
            $entityManager->flush();
            $this->addFlash('success', 'Les fiefs frontaliers culturels ont été mis à jour.');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/updateFrontaliersCulturels.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
            'canEdit' => $canEdit,
        ]);
    }

    /**
     * Calcule automatiquement les voisins géographiques d'un territoire via son GeoJSON.
     */
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::COHERENCE))]
    #[Route('/territoire/{territoire}/compute-voisins-geo', name: 'territoire.computeVoisinsGeo', methods: ['POST'], requirements: ['territoire' => Requirement::DIGITS])]
    public function computeVoisinsGeoAction(
        Request $request,
        GeoJson $geoJson,
        TerritoireRepository $territoireRepository,
        #[MapEntity]
        Territoire $territoire,
    ): JsonResponse {
        if (!$this->isGranted(Role::ADMIN->value)) {
            return new JsonResponse(['error' => 'Accès refusé.'], 403);
        }

        $rawGeoJson = $territoire->getGeojson();
        if (!$rawGeoJson) {
            return new JsonResponse(['error' => "Ce territoire n'a pas de GeoJSON défini."], 422);
        }

        $geoData = json_decode($rawGeoJson, true);
        if (\JSON_ERROR_NONE !== json_last_error()) {
            return new JsonResponse(['error' => 'GeoJSON invalide.'], 422);
        }

        $maxDistance = (float) $request->request->get('max_distance', 10.0);
        $maxDistance = max(0.1, min(100.0, $maxDistance));

        $comparator = $geoJson->setMaxDistance($maxDistance);
        $candidats = $territoireRepository->findWithGeoJson($territoire->getId());

        $voisins = [];
        foreach ($candidats as $candidat) {
            $candidatGeo = json_decode($candidat->getGeojson(), true);
            if (!$candidatGeo) {
                continue;
            }

            $points = $comparator->comparePoints($geoData, $candidatGeo);
            if (0 === \count($points)) {
                continue;
            }

            $distances = array_column($points, 'distance');
            $voisins[] = [
                'id' => $candidat->getId(),
                'nom' => $candidat->getNom(),
                'nb_points' => \count($points),
                'min_distance' => min($distances),
            ];
        }

        usort($voisins, static fn ($a, $b) => $a['min_distance'] <=> $b['min_distance']);

        return new JsonResponse([
            'voisins' => $voisins,
            'max_distance' => $maxDistance,
        ]);
    }

    #[Route('/territoire/geoJsonTest', name: 'territoire.geojson.test')]
    public function testGeoAction(GeoJson $geoJson, TerritoireRepository $territoireRepository): Response
    {
        $mDist = 10.0;
        $comparator = $geoJson->setMaxDistance($mDist);

        /** @var Territoire $asgard */
        $asgard = $territoireRepository->findOneBy(['id' => 80]);
        /** @var Territoire $hyperbore */
        $hyperbore = $territoireRepository->findOneBy(['id' => 28]);

        $pointsCorrespondants = $comparator->comparePoints(json_decode($asgard->getGeojson(), true), json_decode($hyperbore->getGeojson(), true));

        echo 'Comparons la proximité Géo de Asgard avec Hyperborée : <br />';
        foreach ($pointsCorrespondants as $match) {
            echo
                \sprintf("<br />Points trouvés : [%f, %f] et [%f, %f] - Distance : %.2f km\n", $match['point1'][0], $match['point1'][1], $match['point2'][0], $match['point2'][1], $match['distance'])
                    . \PHP_EOL;
        }

        echo '<br /><br />Soit un total de ' . \count($pointsCorrespondants) . ' points géographiquement proches de moins de ' . $mDist . 'km';

        return new Response();
    }

    /**
     * Modifie un territoire.
     */
    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/update', name: 'territoire.update')]
    public function updateAction(Request $request, #[MapEntity] Territoire $territoire): RedirectResponse|Response
    {
        $anciennePosition = $territoire->getCartePosition();
        $form = $this->createForm(TerritoireType::class, $territoire)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $territoire = $form->getData();

            if ($anciennePosition !== $territoire->getCartePosition()) {
                $this->log([
                    'territoire' => $territoire->getId(),
                    'nom' => $territoire->getNom(),
                    'ancienne_position' => $anciennePosition,
                    'nouvelle_position' => $territoire->getCartePosition(),
                ], LogActionType::CARTE_POSITION);
            }

            $this->entityManager->persist($territoire);
            $this->entityManager->flush();
            $this->addFlash('success', 'Le territoire a été mis à jour.');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/update.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Met à jour le blason d'un territoire.
     */
    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/updateBlason', name: 'territoire.updateBlason')]
    public function updateBlasonAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $form = $this->createForm(TerritoireBlasonType::class, $territoire)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $files = $request->files->get($form->getName());

            $path = __DIR__ . '/../../assets/img/blasons/';
            $filename = $files['blason']->getClientOriginalName();
            $extension = $files['blason']->guessExtension();

            if (!$extension || !\in_array($extension, ['png', 'jpg', 'jpeg', 'bmp'])) {
                $this->addFlash('error', 'Désolé, votre image ne semble pas valide (vérifiez le format de votre image)');

                return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
            }

            $blasonFilename = hash('md5', $this->getUserOrDeny()->getUsername() . $filename . time()) . '.' . $extension;

            $imagine = new \Imagine\Gd\Imagine();
            $image = $imagine->open($files['blason']->getPathname());
            $image->resize($image->getSize()->widen(160));
            $image->save($path . $blasonFilename);

            $territoire->setBlason($blasonFilename);
            $entityManager->persist($territoire);
            $entityManager->flush();

            $this->addFlash('success', 'Le blason a été enregistré');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/blason.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/updateBonus', name: 'territoire.updateBonus')]
    public function updateBonusAction(
        Request $request,
        #[MapEntity]
        Territoire $territoire,
        BonusRepository $bonusRepository,
    ): RedirectResponse|Response {
        /*$form = $this->createForm(TerritoireBonusType::class, $territoire->getOriginesBonus())
         ->add('update', SubmitType::class, ['label' => 'Sauvegarder', 'attr' => ['class' => 'btn btn-secondary']]);
         */
        // TODO auto selected existing and check why it's not working
        $bonusChoices = $bonusRepository->findBy(['periode' => BonusPeriode::NATIVE->value], ['titre' => 'ASC']);
        $currentOrigineBonus = $territoire->getOriginesBonus()->last() ?: null;
        $currentBonus = $currentOrigineBonus?->getBonus();
        $form = $this
            ->createFormBuilder()
            ->add('bonus', ChoiceType::class, [
                'label' => 'Choisissez vos bonus',
                'multiple' => false,
                // 'autocomplete' => true,
                'expanded' => true,
                'choices' => $bonusChoices,
                'choice_label' => 'titre',
                'choice_value' => static fn (?Bonus $bonus) => (string) $bonus?->getId(),
                'data' => $currentBonus,
            ])
            ->add('save', SubmitType::class, ['label' => 'Valider '])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $bonus = $form->getData()['bonus'] ?? null;

            foreach ($territoire->getOriginesBonus()->toArray() as $currentOriginesBonus) {
                $territoire->removeOrigineBonus($currentOriginesBonus);
                $this->entityManager->remove($currentOriginesBonus);
            }

            $origineBonus = new OrigineBonus();
            $origineBonus->setBonus($bonus);
            $territoire->addOrigineBonus($origineBonus);
            $this->entityManager->persist($origineBonus);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le territoire a été mis à jour');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/bonus.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/updateCibles', name: 'territoire.updateCibles')]
    public function updateCiblesAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $form = $this->createForm(TerritoireCiblesType::class, $territoire)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $territoire = $form->getData();

            $entityManager->persist($territoire);
            $entityManager->flush();

            $this->addFlash('success', 'Le territoire a été mis à jour');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/cibles.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Met à jour la culture d'un territoire.
     */
    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/updateCulture', name: 'territoire.updateCulture')]
    public function updateCultureAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $form = $this->createForm(TerritoireCultureType::class, $territoire)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($territoire);
            $entityManager->flush();

            $this->addFlash('success', 'Le territoire a été mis à jour');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/culture.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Met à jour les langues d'un territoire.
     *
     * Accessible aux organisateurs/cartographes et au scénariste du groupe
     * propriétaire du territoire (voir TerritoireVoter).
     */
    #[IsGranted(TerritoireVoter::EDIT_LANGUE, subject: 'territoire')]
    #[Route('/territoire/{territoire}/updateLangues', name: 'territoire.updateLangues')]
    public function updateLanguesAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $form = $this->createForm(TerritoireLangueType::class, $territoire)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($territoire);
            $entityManager->flush();

            $this->addFlash('success', 'Le territoire a été mis à jour');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/langue.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Mise à jour de la liste des ingrédients fourni par un territoire.
     */
    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/updateIngredients', name: 'territoire.updateIngredients')]
    public function updateIngredientsAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $form = $this->createForm(TerritoireIngredientsType::class, $territoire)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $territoire = $form->getData();

            $entityManager->persist($territoire);
            $entityManager->flush();

            $this->addFlash('success', 'Le territoire a été mis à jour.');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/updateIngredients.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Ajoute une loi à un territoire.
     */
    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/updateLoi', name: 'territoire.updateLoi')]
    public function updateLoiAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $form = $this->createForm(TerritoireLoiType::class, $territoire)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $territoire = $form->getData();

            $entityManager->persist($territoire);
            $entityManager->flush();

            $this->addFlash('success', 'Le territoire a été mis à jour');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/loi.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Met à jour le statut d'un territoire.
     */
    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/updateStatut', name: 'territoire.updateStatut')]
    public function updateStatutAction(Request $request, #[MapEntity] Territoire $territoire): RedirectResponse|Response
    {
        $form = $this->createForm(TerritoireStatutType::class, $territoire)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($territoire);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le territoire a été mis à jour');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/updateStatut.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Modifie le jeu strategique d'un territoire.
     */
    #[IsGranted(TerritoireVoter::EDIT, subject: 'territoire')]
    #[Route('/territoire/{territoire}/update/strategie', name: 'territoire.updateStrategie')]
    public function updateStrategieAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Territoire $territoire,
    ): RedirectResponse|Response {
        $form = $this->createForm(TerritoireStrategieType::class, $territoire)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $territoire = $form->getData();

            $entityManager->persist($territoire);
            $entityManager->flush();
            $this->addFlash('success', 'Le territoire a été mis à jour.');

            return $this->redirectToRoute('territoire.detail', ['territoire' => $territoire->getId()], 303);
        }

        return $this->render('territoire/updateStrategie.twig', [
            'territoire' => $territoire,
            'form' => $form->createView(),
        ]);
    }
}
