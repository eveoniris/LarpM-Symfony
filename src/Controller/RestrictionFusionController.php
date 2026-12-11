<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Restriction;
use App\Enum\Role;
use App\Repository\RestrictionRepository;
use App\Security\MultiRolesExpression;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Entretien de la liste des restrictions alimentaires : proposer ou non une valeur, fusionner deux valeurs.
 */
#[IsGranted(new MultiRolesExpression(Role::ORGA, Role::GESTION))]
final class RestrictionFusionController extends AbstractController
{
    /**
     * Retire une valeur de la liste proposée, ou l'y remet.
     */
    #[Route('/restriction/{id}/actif', name: 'restriction.actif', methods: ['POST'])]
    public function actifAction(Request $request, #[MapEntity] Restriction $restriction, EntityManagerInterface $entityManager): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('restriction_actif_' . $restriction->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré, recommencez.');

            return $this->redirectToRoute('restriction.list', [], 303);
        }

        if ($restriction->isProtegee()) {
            $this->addFlash('error', '« Aucune » et « Autre » sont toujours proposées.');

            return $this->redirectToRoute('restriction.list', [], 303);
        }

        $restriction->setActif(!$restriction->isActif());
        $entityManager->flush();
        $this->addFlash('success', \sprintf('« %s » %s.', $restriction->getLabel(), $restriction->isActif() ? 'est de nouveau proposée' : 'n\'est plus proposée'));

        return $this->redirectToRoute('restriction.list', [], 303);
    }

    /**
     * Fusionne une valeur dans une autre : les utilisateurs passent sur la valeur gardée, puis la valeur fusionnée est supprimée.
     */
    #[Route('/restriction/{id}/fusionner', name: 'restriction.fusionner')]
    public function fusionnerAction(
        Request $request,
        #[MapEntity]
        Restriction $restriction,
        EntityManagerInterface $entityManager,
        RestrictionRepository $repository,
    ): RedirectResponse|Response {
        if ($restriction->isProtegee()) {
            $this->addFlash('error', '« Aucune » et « Autre » ne peuvent pas être fusionnées.');

            return $this->redirectToRoute('restriction.list', [], 303);
        }

        $form = $this
            ->createFormBuilder()
            ->add('cible', EntityType::class, [
                'class' => Restriction::class,
                'label' => 'Valeur gardée',
                'choice_label' => 'label',
                'placeholder' => 'Choisir la valeur gardée',
                'query_builder' => static fn (RestrictionRepository $r): QueryBuilder => $r
                    ->createQueryBuilder('r')
                    ->where('r <> :source')
                    ->andWhere('r.code IS NULL OR r.code <> :aucune')
                    ->setParameter('source', $restriction)
                    ->setParameter('aucune', Restriction::CODE_AUCUNE)
                    ->orderBy('r.ordre', 'ASC')
                    ->addOrderBy('r.label', 'ASC'),
                'constraints' => [new NotNull(message: 'Choisissez la valeur gardée.')],
            ])
            ->add('save', SubmitType::class, ['label' => 'Fusionner'])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Restriction $cible */
            $cible = $form->get('cible')->getData();
            $label = $restriction->getLabel();

            $reportes = $entityManager->wrapInTransaction(static function (EntityManagerInterface $em) use ($repository, $restriction, $cible): int {
                $reportes = $repository->reporterChoix($restriction, $cible);
                $em->remove($restriction);

                return $reportes;
            });

            $this->addFlash('success', \sprintf('« %s » a été fusionnée dans « %s » (%d utilisateur(s) reporté(s)).', $label, $cible->getLabel(), $reportes));

            return $this->redirectToRoute('restriction.list', [], 303);
        }

        return $this->render('restriction/fusionner.twig', [
            'restriction' => $restriction,
            'nombre' => $restriction->getUsers()->count(),
            'form' => $form,
        ]);
    }
}
