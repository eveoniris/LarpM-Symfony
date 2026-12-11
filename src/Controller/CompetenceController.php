<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Competence;
use App\Entity\Gn;
use App\Enum\LevelType;
use App\Enum\Role;
use App\Form\CompetenceType;
use App\Repository\CompetenceRepository;
use App\Repository\LevelRepository;
use App\Repository\PersonnageRepository;
use App\Security\MultiRolesExpression;
use App\Service\Competence\CompetenceFicheService;
use App\Service\PagerService;
use App\Service\PersonnageService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/competence', name: 'competence.')]
class CompetenceController extends AbstractController
{
    /**
     * Ajout d'une compétence.
     */
    #[Route('/competence/add', name: 'add')]
    #[IsGranted('ROLE_REGLE')]
    public function addAction(Request $request, CompetenceFicheService $competenceFicheService): RedirectResponse|Response
    {
        // La famille et le niveau peuvent être passés en paramètre pour préremplir le formulaire.
        // TODO : dans ce cas, ne proposer que les niveaux encore libres pour cette famille.
        $competence = $competenceFicheService->nouvelle($request->query->get('competenceFamily'), $request->query->get('level'));

        return $this->handleCreateOrUpdate($request, $competence, CompetenceType::class);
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
        if (!$entityCallback) {
            $entityCallback = fn (
                mixed $competence,
                FormInterface $form,
            ): ?Competence => $competence->handleUpload($this->fileUploader);
        }

        return parent::handleCreateOrUpdate(
            request: $request,
            entity: $entity,
            formClass: $formClass,
            breadcrumb: $breadcrumb,
            routes: $routes,
            msg: [
                ...$msg,
                'entity' => $this->translator->trans('competence'),
                'entity_added' => $this->translator->trans('La competence a été ajoutée'),
                'entity_updated' => $this->translator->trans('La competence a été mise à jour'),
                'entity_deleted' => $this->translator->trans('La competence a été supprimée'),
                'entity_list' => $this->translator->trans('Liste des competences'),
                'title_add' => $this->translator->trans('Ajouter une competence'),
                'title_update' => $this->translator->trans('Modifier une competence'),
            ],
            entityCallback: $entityCallback,
        );
    }

    #[Route(
        '/{competence}/delete',
        name: 'delete',
        requirements: ['competence' => Requirement::DIGITS],
        methods: [
            'DELETE',
            'GET',
            'POST',
        ],
    )]
    #[IsGranted('ROLE_REGLE')]
    public function deleteAction(#[MapEntity] Competence $competence): RedirectResponse|Response
    {
        return $this->genericDelete($competence, 'Supprimer une competence', 'La competence a été supprimée', 'competence.list', [
            ['route' => $this->generateUrl('competence.list'), 'name' => 'Liste des compétences'],
            [
                'route' => $this->generateUrl('competence.detail', ['competence' => $competence->getId()]),
                'competence' => $competence->getId(),
                'name' => $competence->getLabel(),
            ],
            ['name' => 'Supprimer une competence'],
        ]);
    }

    /**
     * Detail d'une compétence.
     */
    #[Route('/{competence}', name: 'detail', requirements: ['competence' => Requirement::DIGITS])]
    #[IsGranted('ROLE_USER')]
    public function detailAction(
        #[MapEntity]
        Competence $competence,
        CompetenceFicheService $competenceFicheService,
    ): Response {
        $this->checkHasAccess([Role::REGLE], function () use ($competence, $competenceFicheService): bool {
            $droit = $competenceFicheService->droitLecture($this->getPersonnage(), $competence, $this->isGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA)));
            if (null === $droit) {
                return false;
            }
            $this->setCan($droit, true);

            return true;
        });

        return $this->render('competence/detail.twig', ['competence' => $competence]);
    }

    /**
     * Téléchargement du document lié à une compétence.
     */
    #[Route('/{competence}/document', name: 'document', requirements: ['competence' => Requirement::DIGITS])]
    // TODO a voter strategies ?
    public function getDocumentAction(
        CompetenceRepository $competenceRepository,
        #[MapEntity]
        Competence $competence,
    ): BinaryFileResponse|Response {
        // on ne peut télécharger que les documents des compétences que l'on connait
        if (!$this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $hasCompetence = $competenceRepository->userHasCompetence($this->getUser(), $competence); // $this->getUser()->getPersonnages()->getCompetences()->contains($competence)

        if (!$hasCompetence && !$this->isGranted(Role::REGLE->value)) {
            throw $this->createAccessDeniedException();
        }

        return $this->sendDocument($competence);
    }

    /**
     * Liste des compétences.
     */
    #[Route('', name: 'list')]
    public function indexAction(
        Request $request,
        PagerService $pagerService,
        CompetenceRepository $competenceRepository,
        LevelRepository $levelRepository,
    ): Response {
        $pagerService->setRequest($request)->setRepository($competenceRepository)->setLimit(100);

        $alias = $competenceRepository->getAlias();
        $queryBuilder = $competenceRepository->createQueryBuilder($alias)->orderBy('competenceFamily.label', 'ASC')->addOrderBy('level.index', 'ASC');

        $isAdmin = $this->hasRoles([Role::REGLE, Role::ORGA]);
        $canViewAdmin = $this->isGranted(Role::SCENARISTE->value);

        if (!$isAdmin && !$canViewAdmin) {
            $queryBuilder = $competenceRepository->level($queryBuilder, LevelType::APPRENTICE);
            $queryBuilder = $competenceRepository->secret($queryBuilder, false);
        }

        $parameters = [
            'isAdmin' => $isAdmin,
            'canViewAdmin' => $canViewAdmin,
        ];

        $parameters['pagerService'] = $pagerService;

        // Interface bêta : grille par famille, toutes les compétences sur la même page (une famille ne doit pas être coupée,
        // et le pagineur est plafonné à 100 lignes). Le niveau Grand Maître n'est montré qu'à ceux qui y ont accès.
        if ($this->getUser()?->isUiBeta()) {
            $maxLevel = $isAdmin || $canViewAdmin ? 5 : 4;
            $parameters['levels'] = array_values(array_filter($levelRepository->findBy([], ['index' => 'ASC']), static fn ($level): bool => $level->getIndex() <= $maxLevel));
            $parameters['paginator'] = $competenceRepository
                ->search($pagerService->getSearchValue(), $pagerService->getSearchType(), $pagerService->getOrderBy(), $competenceRepository->getAlias(), $queryBuilder)
                ->getQuery()
                ->getResult();

            return $this->render('competence/list.twig', $parameters);
        }

        $parameters['paginator'] = $competenceRepository->searchPaginated($pagerService, $queryBuilder);

        return $this->render('competence/list.twig', $parameters);
    }

    /**
     * Liste du matériel necessaire par compétence.
     */
    #[Route('/materiel', name: 'materiel')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::REGLE, Role::ORGA), message: 'You are not allowed to access to this.')]
    public function materielAction(CompetenceRepository $competenceRepository): Response
    {
        return $this->render('competence/materiel.twig', ['competences' => $competenceRepository->findAllOrderedByLabel()]);
    }

    #[Route('/{competence}/personnages', name: 'personnages', requirements: ['competence' => Requirement::DIGITS])]
    #[Route('/{competence}/personnages/gn/{gn}', name: 'personnages.gn', requirements: [
        'competence' => Requirement::DIGITS,
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::REGLE, Role::SCENARISTE, Role::ORGA), message: 'You are not allowed to access to this.')]
    public function personnagesAction(
        Request $request,
        #[MapEntity]
        Competence $competence,
        PersonnageService $personnageService,
        PersonnageRepository $personnageRepository,
        #[MapEntity]
        ?Gn $gn = null,
    ): Response {
        $routeName = 'competence.personnages';
        $routeParams = ['competence' => $competence->getId()];
        $twigFilePath = 'personnage/sub_personnages.twig';
        $columnKeys = [
            'colId',
            'colStatut',
            'colNom',
            'colGroupe',
        ]; // check if it's better in PersonnageService
        $competenceFamily = $competence->getCompetenceFamily();
        $exportParams = ['competence' => $competence->getId()] + ($gn ? ['gn' => $gn->getId()] : []);
        $additionalViewParams = [
            'competence' => $competence,
            'exportRoute' => $gn ? 'competence.personnages.gn.export' : 'competence.personnages.export',
            'exportParams' => $exportParams,
            'title' => 'Competence',
            'extraData' => $competenceFamily?->getCompetenceFamilyType()?->value,
            'extraDataTitle' => 'Niveau de ' . $competenceFamily?->getLabel(),
            'breadcrumb' => [
                [
                    'name' => 'Liste des compétences',
                    'route' => $this->generateUrl('competence.list'),
                ],
                [
                    'name' => $competence->getLabel(),
                    'route' => $this->generateUrl('competence.detail', ['competence' => $competence->getId()]),
                ],
                [
                    'name' => 'Personnages ayant cette compétence',
                ],
            ],
        ];

        // handle the request and return an array containing the parameters for the view
        $viewParams = $personnageService->getSearchViewParameters(
            $request,
            $routeName,
            $routeParams,
            $columnKeys,
            $additionalViewParams,
            $personnageRepository->findByElement('competences', $competence, $gn),
        );

        return $this->render($twigFilePath, $viewParams);
    }

    /**
     * Export CSV (par défaut) ou JSON (?format=json) des personnages ayant la compétence.
     */
    #[Route('/{competence}/personnages/export', name: 'personnages.export', requirements: ['competence' => Requirement::DIGITS])]
    #[Route('/{competence}/personnages/gn/{gn}/export', name: 'personnages.gn.export', requirements: [
        'competence' => Requirement::DIGITS,
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::REGLE, Role::SCENARISTE, Role::ORGA), message: 'You are not allowed to access to this.')]
    public function personnagesExportAction(
        Request $request,
        CompetenceFicheService $competenceFicheService,
        #[MapEntity]
        Competence $competence,
        #[MapEntity]
        ?Gn $gn = null,
    ): Response {
        $rows = $competenceFicheService->lignesExportPersonnages($competence, $gn);

        if ('json' === $request->query->get('format')) {
            return new JsonResponse($rows);
        }

        return $this->sendCsv(
            title: 'eveoniris_competence_' . $competence->getId() . ($gn ? '_gn_' . $gn->getId() : '') . '_personnages_' . date('Ymd'),
            header: ['id', 'personnage', 'groupe', 'joueur', 'vivant'],
            dataProvider: $rows,
        );
    }

    /**
     * Retire le document d'une competence.
     */
    #[IsGranted('ROLE_REGLE')]
    #[Route('/{competence}/remove-document', name: 'document.remove', requirements: ['competence' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"competence_document_remove_" ~ args["competence"].getId()'))]
    public function removeDocumentAction(
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Competence $competence,
    ): RedirectResponse {
        $competence->setDocumentUrl(null);

        $entityManager->persist($competence);
        $entityManager->flush();
        $this->addFlash('success', 'La compétence a été mise à jour.');

        return $this->redirectToRoute('competence.detail', ['competence' => $competence->getId()], 303);
    }

    /**
     * Met à jour une compétence.
     */
    #[Route('/{competence}/update', name: 'update')]
    #[IsGranted('ROLE_REGLE')]
    public function updateAction(Request $request, #[MapEntity] Competence $competence): RedirectResponse|Response
    {
        return $this->handleCreateOrUpdate($request, $competence, CompetenceType::class);
    }
}
