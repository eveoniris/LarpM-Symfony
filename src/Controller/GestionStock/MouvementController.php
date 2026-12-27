<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\User;
use App\Service\StockPersonneService;
use App\Service\StockRechercheService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Journal des objets : transferts, créations et modifications. Réservé à la logistique (pas aux scénaristes).
 */
#[IsGranted('STOCK_LOGISTIQUE')]
#[Route('/gestion-stock/mouvements')]
class MouvementController extends GestionStockController
{
    public function __construct(
        private readonly StockRechercheService $recherche,
    ) {
    }

    #[Route('', name: 'gestion_stock.mouvement.liste', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $date = ['widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false];
        $form = $this
            ->createFormBuilder(null, ['method' => 'GET', 'csrf_protection' => false, 'allow_extra_fields' => true])
            ->add('q', TextType::class, ['required' => false, 'label' => 'Objet (numéro ou nom)'])
            ->add('type', ChoiceType::class, [
                'required' => false,
                'label' => 'Type de mouvement',
                'placeholder' => 'Tous',
                'choices' => array_combine(StockRechercheService::TYPES_MOUVEMENTS, StockRechercheService::TYPES_MOUVEMENTS),
            ])
            ->add('responsable', EntityType::class, [
                'class' => User::class,
                'choices' => $this->recherche->responsablesMouvements(),
                'choice_label' => static fn (User $u): string => StockPersonneService::nom($u),
                'required' => false,
                'label' => 'Responsable',
                'placeholder' => 'Tous',
            ])
            ->add('du', DateType::class, ['label' => 'Du'] + $date)
            ->add('au', DateType::class, ['label' => 'Au'] + $date)
            ->add('filtrer', SubmitType::class, ['label' => 'Filtrer'])
            ->getForm();
        $form->handleRequest($request);
        $query = $request->query->all();
        unset($query['page']);

        return $this->afficher('mouvement/liste.twig', [
            'form' => $form->createView(),
            'resultat' => $this->recherche->rechercherMouvements($form->isSubmitted() ? (array) $form->getData() : [], $this->numeroPage($request)),
            'query' => $query,
            'route' => 'gestion_stock.mouvement.liste',
            'routeParams' => [],
        ]);
    }
}
