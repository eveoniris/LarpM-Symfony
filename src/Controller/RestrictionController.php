<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Restriction;
use App\Enum\Role;
use App\Form\RestrictionDeleteType;
use App\Form\RestrictionType;
use App\Repository\RestrictionRepository;
use App\Security\MultiRolesExpression;
use App\Service\PagerService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Liste fermée des restrictions alimentaires, tenue par la gestion.
 *
 * Une valeur choisie par des utilisateurs ne se supprime pas : on la retire de la liste proposée
 * ou on la fusionne dans une autre (RestrictionFusionController). « Aucune » et « Autre » restent toujours proposées.
 */
#[IsGranted(new MultiRolesExpression(Role::ORGA, Role::GESTION))]
class RestrictionController extends AbstractController
{
    #[Route('/restriction/add', name: 'restriction.add')]
    public function addAction(Request $request, EntityManagerInterface $entityManager, RestrictionRepository $repository): RedirectResponse|Response
    {
        $form = $this
            ->createForm(RestrictionType::class, new Restriction(), ['categories' => $repository->findCategories()])
            ->add('save', SubmitType::class, ['label' => 'Enregistrer'])
            ->add('save_continue', SubmitType::class, ['label' => 'Enregistrer et ajouter une autre']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Restriction $restriction */
            $restriction = $form->getData();
            $restriction->setAuteur($this->getUser());

            $entityManager->persist($restriction);
            $entityManager->flush();

            $this->addFlash('success', 'La restriction « ' . $restriction->getLabel() . ' » a été ajoutée.');

            $continuer = $form->get('save_continue');

            return $this->redirectToRoute($continuer instanceof ClickableInterface && $continuer->isClicked() ? 'restriction.add' : 'restriction.list', [], 303);
        }

        return $this->render('restriction/add.twig', ['form' => $form, 'categories' => $repository->findCategories()]);
    }

    #[Route('/restriction/update/{id}', name: 'restriction.update')]
    public function updateAction(
        Request $request,
        #[MapEntity]
        Restriction $restriction,
        EntityManagerInterface $entityManager,
        RestrictionRepository $repository,
    ): RedirectResponse|Response {
        $form = $this
            ->createForm(RestrictionType::class, $restriction, [
                'categories' => $repository->findCategories(),
                'valeur_speciale' => $restriction->isProtegee(),
            ])
            ->add('save', SubmitType::class, ['label' => 'Enregistrer']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'La restriction « ' . $restriction->getLabel() . ' » a été modifiée.');

            return $this->redirectToRoute('restriction.list', [], 303);
        }

        return $this->render('restriction/update.twig', ['restriction' => $restriction, 'form' => $form, 'categories' => $repository->findCategories()]);
    }

    /**
     * Suppression, seulement pour une valeur que personne n'a choisie (hors « Aucune » et « Autre »).
     */
    #[Route('/restriction/delete/{id}', name: 'restriction.delete')]
    public function deleteAction(Request $request, #[MapEntity] Restriction $restriction, EntityManagerInterface $entityManager): Response
    {
        if ($restriction->isProtegee() || !$restriction->getUsers()->isEmpty()) {
            $this->addFlash(
                'error',
                'Seule une valeur que personne n\'a choisie peut être supprimée (« Aucune » et « Autre » sont protégées). Sinon, retirez-la de la liste proposée ou fusionnez-la dans une autre.',
            );

            return $this->redirectToRoute('restriction.list', [], 303);
        }

        $form = $this->createForm(RestrictionDeleteType::class, $restriction)->add('save', SubmitType::class, ['label' => 'Supprimer']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->remove($restriction);
            $entityManager->flush();

            $this->addFlash('success', 'La restriction « ' . $restriction->getLabel() . ' » a été supprimée.');

            return $this->redirectToRoute('restriction.list', [], 303);
        }

        return $this->render('restriction/delete.twig', ['restriction' => $restriction, 'form' => $form]);
    }

    #[Route('/restriction/detail/{id}', name: 'restriction.detail')]
    public function detailAction(#[MapEntity] Restriction $restriction): Response
    {
        return $this->render('restriction/detail.twig', ['restriction' => $restriction]);
    }

    #[Route('/restriction/download', name: 'restriction.download')]
    public function downloadAction(RestrictionRepository $repository): StreamedResponse
    {
        return $this->csvIso('eveoniris_restrictions', ['nom', 'categorie', 'proposee', 'nombre'], static function () use ($repository): iterable {
            foreach ($repository->findAllAvecNombre() as $ligne) {
                yield [$ligne[0]->getLabel(), $ligne[0]->getCategorie() ?? '', $ligne[0]->isActif() ? 'oui' : 'non', $ligne['nombre']];
            }
        });
    }

    #[Route('/restriction/list', name: 'restriction.list')]
    public function listAction(Request $request, PagerService $pagerService, RestrictionRepository $repository): Response
    {
        // Liste courte : une seule page jusqu'à 100 valeurs (plafond du socle). Sans tri valide demandé, ordre
        // d'affichage du formulaire (par section).
        $pagerService->setRequest($request)->setRepository($repository)->setLimit(100);
        $trisValides = array_filter(array_keys($pagerService->getOrderBy()->getOrders()), static fn (string $champ): bool => $repository->isAllowedAttribute($champ, $repository->sortAttributes()));
        $parSection = [] === $trisValides;

        return $this->render('restriction/list.twig', [
            'pagerService' => $pagerService,
            'paginator' => $repository->searchPaginated($pagerService, $parSection ? $repository->createListeQueryBuilder() : null),
            'nombres' => $repository->nombresUtilisateurs(),
        ]);
    }

    #[Route('/restriction/print', name: 'restriction.print')]
    public function printAction(RestrictionRepository $repository): Response
    {
        return $this->render('restriction/print.twig', ['restrictions' => $repository->findAllOrderedByLabel()]);
    }
}
