<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Repository\StockLocalisationRepository;
use App\Repository\StockRangementRepository;
use App\Service\StockRangementService;
use App\Service\StockRechercheService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Onglet « Rangements ». Voir : logistique. Modifier : administrateur du stock ou responsable de la localisation.
 */
#[IsGranted('STOCK_LOGISTIQUE')]
#[Route('/gestion-stock/rangements')]
class RangementController extends GestionStockController
{
    public function __construct(
        private readonly StockRangementService $rangements,
        private readonly StockRangementRepository $depot,
        private readonly StockLocalisationRepository $localisations,
        private readonly StockRechercheService $recherche,
    ) {
    }

    #[Route('', name: 'gestion_stock.rangement.liste', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $localisations = $this->localisations->findBy([], ['nom' => 'ASC']);
        $id = $request->query->getInt('localisation');
        $choisie = array_find($localisations, static fn (StockLocalisation $l): bool => $l->getId() === $id);

        if (null === $choisie && !$this->isGranted('STOCK_ADMIN')) {
            // Responsable d'une localisation : la sienne s'ouvre directement.
            $choisie = array_find($localisations, fn (StockLocalisation $l): bool => $this->isGranted('STOCK_MODIFIER', $l));
        }

        return $this->afficher('rangement/liste.twig', [
            'localisations' => $localisations,
            'localisation' => $choisie,
            'rangements' => null === $choisie ? [] : $this->depot->findByLocalisation($choisie),
            'nombres' => null === $choisie ? [] : $this->recherche->nombreObjetsParRangement($choisie),
        ]);
    }

    #[Route('/nouveau/{id<\d+>}', name: 'gestion_stock.rangement.nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request, int $id): Response
    {
        $localisation = $this->charger(StockLocalisation::class, $id);
        $this->denyAccessUnlessGranted('STOCK_MODIFIER', $localisation);
        $form = $this
            ->constructeur(['actif' => true])
            ->add('enregistrer', SubmitType::class, ['label' => 'Créer le rangement'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            if ($this->executer(fn () => $this->rangements->creer($localisation, (string) $d['code'], $d['type'], $d['couleur'], $d['commentaire'], (bool) $d['actif']), 'Rangement créé.')) {
                return $this->redirectToRoute('gestion_stock.rangement.liste', ['localisation' => $id], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Nouveau rangement dans ' . $localisation->getCode(),
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.rangement.liste', ['localisation' => $id]),
            'aide' => 'Le code d’un rangement est unique dans sa localisation.',
        ]);
    }

    #[Route('/{id<\d+>}/modifier', name: 'gestion_stock.rangement.modifier', methods: ['GET', 'POST'])]
    public function modifier(Request $request, int $id): Response
    {
        $rangement = $this->charger(StockRangement::class, $id);
        $this->denyAccessUnlessGranted('STOCK_MODIFIER', $rangement);
        $localisation = $rangement->getLocalisation() ?? throw $this->createNotFoundException('Ce rangement n’a pas de localisation.');
        $nombreObjets = $this->recherche->nombreObjetsParRangement($localisation)[$id] ?? 0;
        $avertissement = sprintf('Si vous changez la localisation, les %d objet(s) rangés ici seront déplacés avec le rangement. Un mouvement sera enregistré pour chacun. Confirmer ?', $nombreObjets);
        $attributs = [
            'onsubmit' =>
                'var l=this.querySelector("select[name$=\'[localisation]\']");return !l||l.value==="'
                    . $localisation->getId()
                    . '"||confirm('
                    . json_encode($avertissement, JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_APOS)
                    . ');',
        ];
        $form = $this
            ->constructeur([
                'code' => $rangement->getCode(),
                'type' => $rangement->getType(),
                'couleur' => $rangement->getCouleur(),
                'commentaire' => $rangement->getDescription(),
                'actif' => $rangement->isActif(),
                'localisation' => $localisation,
            ], $attributs)
            ->add('localisation', EntityType::class, [
                'class' => StockLocalisation::class,
                'choice_filter' => fn (?StockLocalisation $l): bool => null === $l || $this->isGranted('STOCK_MODIFIER', $l),
                'choice_label' => static fn (StockLocalisation $l): string => $l->getCode() . ' — ' . $l->getNom(),
                'label' => 'Localisation',
            ])
            ->add('enregistrer', SubmitType::class, ['label' => 'Enregistrer'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            $deplaces = 0;
            $reussi = $this->executer(function () use ($rangement, $d, &$deplaces): void {
                $deplaces = $this->rangements->modifier($rangement, (string) $d['code'], $d['type'], $d['couleur'], $d['commentaire'], (bool) $d['actif'], $d['localisation'], $this->utilisateur());
            }, 'Rangement modifié.');
            if ($reussi) {
                if ($deplaces > 0) {
                    $this->addFlash('info', sprintf('%d objet(s) ont suivi le rangement ; un mouvement a été enregistré pour chacun.', $deplaces));
                }

                return $this->redirectToRoute('gestion_stock.rangement.liste', ['localisation' => $d['localisation']->getId()], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Modifier le rangement ' . $rangement->getCode(),
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.rangement.liste', ['localisation' => $localisation->getId()]),
            'aide' => sprintf('Ce rangement contient %d objet(s). Si vous changez sa localisation, ils seront tous déplacés avec lui (un mouvement est enregistré pour chacun).', $nombreObjets),
        ]);
    }

    /**
     * @param array<string, mixed>  $donnees
     * @param array<string, string> $attributs
     */
    private function constructeur(array $donnees, array $attributs = []): FormBuilderInterface
    {
        return $this
            ->createFormBuilder($donnees, ['attr' => $attributs])
            ->add('code', TextType::class, ['label' => 'Code', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 20)]])
            ->add('type', ChoiceType::class, [
                'required' => false,
                'label' => 'Type',
                'placeholder' => '(non renseigné)',
                'choices' => array_combine(StockRangement::TYPES, StockRangement::TYPES),
            ])
            ->add('couleur', ChoiceType::class, [
                'required' => false,
                'label' => 'Couleur',
                'placeholder' => '(non renseignée)',
                'choices' => array_combine(StockObjet::COULEURS, StockObjet::COULEURS),
            ])
            ->add('commentaire', TextType::class, [
                'required' => false,
                'label' => 'Commentaire court',
                'attr' => ['maxlength' => StockRangementService::COMMENTAIRE_MAX],
                'constraints' => [new Assert\Length(max: StockRangementService::COMMENTAIRE_MAX)],
            ])
            ->add('actif', CheckboxType::class, ['required' => false, 'label' => 'Actif']);
    }
}
