<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Bonus;
use App\Entity\Espece;
use App\Entity\EspeceBonus;
use App\Entity\PersonnageBonus;
use App\Entity\User;
use App\Enum\LogActionType;
use App\Enum\PersonnageBonusSource;
use App\Enum\Role;
use App\Enum\Status;
use App\Form\Espece\EspeceType;
use App\Repository\BonusRepository;
use App\Repository\EspeceRepository;
use App\Repository\PersonnageRepository;
use App\Security\MultiRolesExpression;
use App\Service\EspeceBonusPropagation;
use App\Service\PagerService;
use App\Service\PersonnageService;
use DateTime;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/espece', name: 'espece.')]
class EspeceController extends AbstractController
{
    #[Route(name: 'index')]
    #[Route(name: 'list')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::COHERENCE, Role::CARTOGRAPHE, Role::SCENARISTE), message: 'You are not allowed to access to this.')]
    public function indexAction(Request $request, PagerService $pagerService, EspeceRepository $repository, PersonnageService $personnageService): Response
    {
        $pagerService->setRequest($request)->setRepository($repository);

        $this->setCan(self::IS_ADMIN, $this->isGranted(Role::COHERENCE->value));

        return $this->render('espece/list.twig', [
            'pagerService' => $pagerService,
            'paginator' => $repository->searchPaginated($pagerService),
            'humainId' => $personnageService->getHumanEspeceId(),
        ]);
    }

    #[Route('/add', name: 'add')]
    #[IsGranted(new MultiRolesExpression(Role::COHERENCE))]
    public function addAction(Request $request): RedirectResponse|Response
    {
        return $this->handleCreateOrUpdate($request, new Espece(), EspeceType::class);
    }

    #[Route('/{espece}/detail', name: 'detail', requirements: ['espece' => Requirement::DIGITS])]
    #[IsGranted('ROLE_USER')]
    public function detailAction(#[MapEntity] Espece $espece, PersonnageService $personnageService): Response
    {
        $this->checkHasAccess([Role::ORGA, Role::COHERENCE, Role::CARTOGRAPHE, Role::SCENARISTE], function () use ($espece, $personnageService) {
            /** @var User $user */
            $user = $this->getUser();
            foreach ($user->getPersonnages() as $personnage) {
                if ($personnageService->hasEspece($personnage, $espece)) {
                    return true;
                }
            }

            return false;
        });

        $isAdmin = $this->hasRoles([Role::ORGA, Role::COHERENCE, Role::CARTOGRAPHE, Role::SCENARISTE]);

        return $this->render('espece/detail.twig', [
            'espece' => $espece,
            'isAdmin' => $isAdmin,
            'humainId' => $personnageService->getHumanEspeceId(),
        ]);
    }

    #[Route('/{espece}/udpate', name: 'update', requirements: ['espece' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::COHERENCE))]
    public function updateAction(Request $request, #[MapEntity] Espece $espece): RedirectResponse|Response
    {
        return $this->handleCreateOrUpdate($request, $espece, EspeceType::class);
    }

    #[Route('/{espece}/delete', name: 'delete', requirements: ['espece' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    #[IsGranted(new MultiRolesExpression(Role::COHERENCE))]
    public function deleteAction(Request $request, #[MapEntity] Espece $espece, EspeceRepository $repository, PersonnageService $personnageService): RedirectResponse|Response
    {
        // L'espèce par défaut est verrouillée : ni confirmation, ni suppression
        if ($personnageService->isHumanEspece($espece)) {
            $this->addFlash('error', "L'espèce par défaut « " . $espece->getLabel() . ' » ne peut pas être supprimée.');

            return $this->redirectToRoute('espece.detail', ['espece' => $espece->getId()], 303);
        }

        $nombre = $repository->countPersonnages($espece);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('espece_delete_' . (int) $espece->getId(), $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            // Règle : tout ou rien. Les personnages perdent l'espèce et les bonus qu'elle donnait (source ESPECE ou inconnue) ;
            // les bonus d'autres sources (MANUEL, ORIGINE) sont conservés, seul leur lien vers l'espèce est coupé. EspeceBonus part en cascade.
            $this->entityManager->wrapInTransaction(function () use ($espece): void {
                $this->entityManager
                    ->createQuery('DELETE FROM ' . PersonnageBonus::class . ' pb WHERE pb.espece = :espece AND (pb.source = :source OR pb.source IS NULL)')
                    ->setParameters(['espece' => $espece, 'source' => PersonnageBonusSource::ESPECE->value])
                    ->execute();
                $this->entityManager
                    ->createQuery('UPDATE ' . PersonnageBonus::class . ' pb SET pb.espece = NULL WHERE pb.espece = :espece')
                    ->setParameter('espece', $espece)
                    ->execute();
                $this->entityManager->getConnection()->executeStatement('DELETE FROM espece_personnage WHERE espece_id = :espece', ['espece' => $espece->getId()]);
                $this->entityManager->remove($espece);
                $this->entityManager->flush();
            });

            $this->addFlash('success', \sprintf("L'espèce a été supprimée et retirée de %d personnage(s).", $nombre));

            return $this->redirectToRoute('espece.list', [], 303);
        }

        return $this->render('espece/delete.twig', [
            'espece' => $espece,
            'nombre' => $nombre,
            'bonus' => $repository->findBonusActifsAvecPersonnages($espece),
        ]);
    }

    #[Route('/{espece}/personnages', name: 'personnages', requirements: ['espece' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::COHERENCE, Role::CARTOGRAPHE, Role::SCENARISTE))]
    public function personnagesAction(
        Request $request,
        #[MapEntity]
        Espece $espece,
        PersonnageService $personnageService,
        PersonnageRepository $personnageRepository,
    ): Response {
        $routeName = 'espece.personnages';
        $routeParams = ['espece' => $espece->getId()];
        $twigFilePath = 'personnage/sub_personnages.twig';
        $columnKeys = ['colId', 'colStatut', 'colNom', 'colClasse', 'colGroupe', 'colUser'];
        $additionalViewParams = [
            'espece' => $espece,
            'title' => 'Espèces',
            'breadcrumb' => [
                [
                    'name' => 'Liste des espèces',
                    'route' => $this->generateUrl('espece.list'),
                ],
                [
                    'name' => $espece->getLabel(),
                    'route' => $this->generateUrl('espece.detail', ['espece' => $espece->getId()]),
                ],
                [
                    'name' => 'Personnages ayant cette espèce',
                ],
            ],
        ];

        $viewParams = $personnageService->getSearchViewParameters($request, $routeName, $routeParams, $columnKeys, $additionalViewParams, $personnageRepository->findByElement('especes', $espece));

        return $this->render($twigFilePath, $viewParams);
    }

    #[Route('/{espece}/bonus', name: 'bonus', requirements: ['espece' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::COHERENCE))]
    public function bonusAction(
        Request $request,
        #[MapEntity]
        Espece $espece,
        BonusRepository $bonusRepository,
        EspeceBonusPropagation $propagation,
    ): RedirectResponse|Response {
        $bonusChoices = $bonusRepository->findBy([], ['titre' => 'ASC']);

        $form = $this
            ->createFormBuilder()
            ->add('bonus', EntityType::class, [
                'required' => true,
                'label' => 'Choisissez un bonus à ajouter',
                'class' => Bonus::class,
                'choices' => $bonusChoices,
                'choice_label' => static fn (Bonus $bonus) => ($bonus->getTitre() ?? '—') . ' (' . ($bonus->getType()?->value ?? '?') . ')',
                'autocomplete' => true,
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Ajouter le bonus',
                'attr' => ['class' => 'btn btn-secondary'],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Bonus $bonus */
            $bonus = $form->getData()['bonus'];

            $dejaPresent = $espece->getEspeceBonus()->exists(static fn (int $cle, EspeceBonus $existant): bool => $existant->getBonus()?->getId() === $bonus->getId());
            if ($dejaPresent) {
                $this->addFlash('warning', 'Cette espèce a déjà ce bonus.');

                return $this->redirectToRoute('espece.bonus', ['espece' => $espece->getId()], 303);
            }

            $especeBonus = new EspeceBonus();
            $especeBonus
                ->setEspece($espece)
                ->setBonus($bonus)
                ->setCreationDate(new DateTime())
                ->setStatus(Status::ACTIVE);

            $espece->addEspeceBonus($especeBonus);
            $this->entityManager->persist($especeBonus);
            $this->entityManager->flush();

            // Règle : le bonus profite à tous les membres vivants de l'espèce
            $nombre = $propagation->propagerAjout($especeBonus);
            $this->log(['espece' => $espece->getId(), 'bonus' => $bonus->getId(), 'action' => 'ajout', 'personnages' => $nombre], LogActionType::ESPECE_BONUS_PROPAGATION, true);

            $this->addFlash('success', \sprintf('Le bonus a été ajouté à l\'espèce et donné à %d personnage(s) vivant(s).', $nombre));

            return $this->redirectToRoute('espece.bonus', ['espece' => $espece->getId()], 303);
        }

        return $this->render('espece/bonus.twig', [
            'espece' => $espece,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{espece}/bonus/{especeBonus}/delete', name: 'bonus.delete', requirements: ['espece' => Requirement::DIGITS, 'especeBonus' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(new MultiRolesExpression(Role::COHERENCE))]
    public function bonusDeleteAction(
        Request $request,
        #[MapEntity]
        Espece $espece,
        #[MapEntity]
        EspeceBonus $especeBonus,
        EspeceBonusPropagation $propagation,
    ): RedirectResponse {
        if ($especeBonus->getEspece()?->getId() !== $espece->getId()) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid('espece_bonus_delete_' . (int) $especeBonus->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $bonus = $especeBonus->getBonus();

        // Règle : un bonus retiré de l'espèce l'est pour tous ses membres (tout ou rien)
        $nombre = $this->entityManager->wrapInTransaction(function () use ($espece, $especeBonus, $bonus, $propagation): int {
            $nombre = $bonus ? $propagation->propagerRetrait($espece, $bonus) : 0;
            $espece->removeEspeceBonus($especeBonus);
            $this->entityManager->remove($especeBonus);
            $this->log(['espece' => $espece->getId(), 'bonus' => $bonus?->getId(), 'action' => 'retrait', 'personnages' => $nombre], LogActionType::ESPECE_BONUS_PROPAGATION);
            $this->entityManager->flush();

            return $nombre;
        });

        $this->addFlash('success', \sprintf('Le bonus a été retiré de l\'espèce et de %d personnage(s).', $nombre));

        return $this->redirectToRoute('espece.bonus', ['espece' => $espece->getId()], 303);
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
                'entity' => $this->translator->trans('espece'),
                'entity_added' => $this->translator->trans("L'espèce a été ajoutée"),
                'entity_updated' => $this->translator->trans("L'espèce a été mise à jour"),
                'entity_deleted' => $this->translator->trans("L'espèce a été supprimée"),
                'entity_list' => $this->translator->trans('Liste des espèces'),
                'title_add' => $this->translator->trans('Ajouter une espèce'),
                'title_update' => $this->translator->trans('Modifier une espèce'),
                ...$msg,
            ],
            entityCallback: $entityCallback,
        );
    }
}
