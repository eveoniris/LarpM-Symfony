<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\StockTag;
use App\Service\StockObjetService;
use App\Service\StockPhotoService;
use App\Service\StockRechercheService;
use App\Service\StockTransfertService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('STOCK_LIRE')]
#[Route('/gestion-stock/objets')]
class ObjetController extends GestionStockController
{
    private const NATURES = ['HRP' => 'HRP', 'RP' => 'RP', 'ODJ' => 'ODJ'];
    private const ETATS = ['Bon état' => 'Bon état', 'Abîmé réparable' => 'Abîmé réparable', 'Vendu' => 'Vendu', 'Détruit' => 'Détruit', 'Perdu' => 'Perdu'];
    private const STATUTS = ['En stock' => 'En stock', 'Emprunté' => 'Emprunté', 'Hors stock' => 'Hors stock'];
    private const UNITES = ['U' => 'U', 'Litre' => 'Litre', 'Kg' => 'Kg', 'Mètre' => 'Mètre'];

    public function __construct(
        private readonly StockObjetService $objets,
        private readonly StockRechercheService $recherche,
        private readonly StockTransfertService $transferts,
        private readonly StockPhotoService $photos,
    ) {
    }

    #[Route('', name: 'gestion_stock.objet.liste', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $form = $this
            ->createFormBuilder(null, ['method' => 'GET', 'csrf_protection' => false, 'allow_extra_fields' => true])
            ->add('q', TextType::class, ['required' => false, 'label' => 'Recherche (numéro, nom, description)'])
            ->add('localisation', EntityType::class, [
                'class' => StockLocalisation::class,
                'choice_label' => fn (StockLocalisation $l) => $l->getCode() . ' — ' . $l->getNom(),
                'required' => false,
                'placeholder' => 'Toutes',
                'label' => 'Localisation',
            ])
            ->add('rangement', EntityType::class, [
                'class' => StockRangement::class,
                'choice_label' => fn (StockRangement $r) => $r->getLocalisation()?->getCode() . ' / ' . $r->getCode(),
                'required' => false,
                'placeholder' => 'Tous',
                'label' => 'Rangement',
            ])
            ->add('tag', EntityType::class, ['class' => StockTag::class, 'choice_label' => 'nom', 'required' => false, 'placeholder' => 'Toutes', 'label' => 'Étiquette'])
            ->add('nature', ChoiceType::class, ['choices' => self::NATURES, 'required' => false, 'placeholder' => 'Toutes', 'label' => 'Nature'])
            ->add('etat', ChoiceType::class, ['choices' => self::ETATS, 'required' => false, 'placeholder' => 'Tous', 'label' => 'État'])
            ->add('statut', ChoiceType::class, ['choices' => self::STATUTS, 'required' => false, 'placeholder' => 'Tous', 'label' => 'Statut'])
            ->add('proprietaire', TextType::class, ['required' => false, 'label' => 'Propriétaire'])
            ->add('filtrer', SubmitType::class, ['label' => 'Filtrer'])
            ->getForm();
        $form->handleRequest($request);
        $filtres = $form->isSubmitted() ? (array) $form->getData() : [];

        $resultat = $this->recherche->rechercherObjets($filtres, $this->numeroPage($request));
        $query = $request->query->all();
        unset($query['page']);

        return $this->afficher('objet/liste.twig', ['form' => $form->createView(), 'resultat' => $resultat, 'query' => $query, 'route' => 'gestion_stock.objet.liste', 'routeParams' => []]);
    }

    #[IsGranted('STOCK_LOGISTIQUE')]
    #[Route('/nouveau', name: 'gestion_stock.objet.nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        $form = $this
            ->formulaireObjet($this->createFormBuilder(['nombre' => 1, 'unite' => 'U', 'etat' => 'Bon état', 'nature' => 'HRP', 'empruntable' => true]), true)
            ->add('enregistrer', SubmitType::class, ['label' => 'Créer l’objet'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $donnees = $form->getData();
            $tags = array_map(static fn (StockTag $t): int => (int) $t->getId(), (array) ($donnees['tags'] ?? []));
            $objet = null;
            $reussi = $this->executer(function () use ($donnees, $tags, &$objet): void {
                if (!$this->isGranted('STOCK_MODIFIER', $donnees['localisation'])) {
                    throw new \LogicException('Vous n’avez pas le droit de créer un objet dans cette localisation : elle n’est pas sous votre responsabilité.');
                }
                $objet = $this->objets->creer($donnees, $tags);
            }, 'Objet créé.');
            if ($reussi && null !== $objet) {
                $this->avertirNomenclature($objet);

                return $this->redirectToRoute('gestion_stock.objet.fiche', ['id' => $objet->getId()], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Nouvel objet',
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.objet.liste'),
            'aide' => 'Le numéro est saisi à la main, au format FAMILLE-LOCALISATION-RANGEMENT (ex. LOG-ORAN2-AK002). Les étiquettes proposées sont celles qui existent déjà.',
        ]);
    }

    #[Route('/{id<\d+>}', name: 'gestion_stock.objet.fiche', methods: ['GET'])]
    public function fiche(Request $request, int $id): Response
    {
        $objet = $this->charger(StockObjet::class, $id);

        return $this->afficher('objet/fiche.twig', [
            'objet' => $objet,
            'quantites' => $this->recherche->quantitesObjet($objet),
            'mouvements' => $this->isGranted('STOCK_LOGISTIQUE') ? $this->recherche->mouvementsObjet($objet) : null,
            'photo' => null !== $this->photos->chemin($objet),
        ]);
    }

    #[Route('/{id<\d+>}/modifier', name: 'gestion_stock.objet.modifier', methods: ['GET', 'POST'])]
    public function modifier(Request $request, int $id): Response
    {
        $objet = $this->charger(StockObjet::class, $id);
        $this->denyAccessUnlessGranted('STOCK_MODIFIER', $objet);
        $form = $this
            ->formulaireObjet($this->createFormBuilder([
                'numero' => $objet->getNumero(),
                'nom' => $objet->getNom(),
                'nature' => $objet->getNature(),
                'description' => $objet->getDescription(),
                'sousRangement' => $objet->getSousRangement(),
                'etat' => $objet->getEtat(),
                'proprietaire' => $objet->getProprietaire(),
                'nombre' => $objet->getNombre(),
                'unite' => $objet->getUnite(),
                'empruntable' => $objet->isEmpruntable(),
                'commentaire' => $objet->getCommentaire(),
                'statut' => $objet->getStatut(),
                'tags' => $objet->getTags()->toArray(),
            ]), false)
            ->add('statut', ChoiceType::class, ['choices' => self::STATUTS, 'label' => 'Statut'])
            ->add('enregistrer', SubmitType::class, ['label' => 'Enregistrer'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $donnees = $form->getData();
            $tags = array_map(static fn (StockTag $t): int => (int) $t->getId(), (array) ($donnees['tags'] ?? []));
            unset($donnees['tags']);
            if ($this->executer(fn () => $this->objets->modifier($objet, $donnees, $tags), 'Objet modifié.')) {
                return $this->redirectToRoute('gestion_stock.objet.fiche', ['id' => $objet->getId()], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Modifier ' . $objet->getNumero(),
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.objet.fiche', ['id' => $id]),
            'aide' => 'Pour changer l’objet de place, utilisez « Transférer » : l’historique des mouvements est alors conservé.',
        ]);
    }

    #[Route('/{id<\d+>}/transferer', name: 'gestion_stock.objet.transferer', methods: ['GET', 'POST'])]
    public function transferer(Request $request, int $id): Response
    {
        $objet = $this->charger(StockObjet::class, $id);
        $this->denyAccessUnlessGranted('STOCK_MODIFIER', $objet);
        $form = $this
            ->createFormBuilder(['quantite' => $objet->getNombre()])
            ->add('quantite', IntegerType::class, ['label' => 'Quantité à transférer', 'constraints' => [new Assert\Positive()]])
            ->add('localisation', EntityType::class, [
                'class' => StockLocalisation::class,
                'choice_label' => fn (StockLocalisation $l) => $l->getCode() . ' — ' . $l->getNom(),
                'label' => 'Localisation de destination',
            ])
            ->add('rangement', EntityType::class, [
                'class' => StockRangement::class,
                'choice_label' => fn (StockRangement $r) => $r->getLocalisation()?->getCode() . ' / ' . $r->getCode(),
                'required' => false,
                'placeholder' => '(aucun)',
                'label' => 'Rangement de destination',
            ])
            ->add('nouveauNumero', TextType::class, ['required' => false, 'label' => 'Nouveau numéro (obligatoire pour un transfert partiel)'])
            ->add('commentaire', TextareaType::class, ['required' => false, 'label' => 'Commentaire'])
            ->add('enregistrer', SubmitType::class, ['label' => 'Transférer'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            $reussi = $this->executer(fn () => $this->transferts->transferer(
                $objet,
                (int) $d['quantite'],
                $d['localisation'],
                $d['rangement'],
                $this->utilisateur(),
                $d['nouveauNumero'],
                $d['commentaire'],
            ), 'Transfert enregistré.');
            if ($reussi) {
                return $this->redirectToRoute('gestion_stock.objet.fiche', ['id' => $id], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Transférer ' . $objet->getNumero(),
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.objet.fiche', ['id' => $id]),
            'aide' => 'Transfert total : la fiche change de place. Transfert partiel : une nouvelle fiche est créée avec un nouveau numéro. Seule la quantité disponible (non empruntée) peut être déplacée.',
        ]);
    }

    private function formulaireObjet(FormBuilderInterface $builder, bool $creation): FormBuilderInterface
    {
        $builder
            ->add('numero', TextType::class, ['label' => 'Numéro d’inventaire', 'constraints' => [new Assert\NotBlank()]])
            ->add('nom', TextType::class, ['label' => 'Nom', 'constraints' => [new Assert\NotBlank()]])
            ->add('nature', ChoiceType::class, ['choices' => self::NATURES, 'label' => 'Nature'])
            ->add('description', TextareaType::class, ['required' => false, 'label' => 'Description']);

        if ($creation) {
            $builder
                ->add('localisation', EntityType::class, [
                    'class' => StockLocalisation::class,
                    'query_builder' => fn ($r) => $r->createQueryBuilder('l')->andWhere('l.actif = true')->orderBy('l.code'),
                    'choice_filter' => fn (?StockLocalisation $l) => null === $l || $this->isGranted('STOCK_MODIFIER', $l),
                    'choice_label' => fn (StockLocalisation $l) => $l->getCode() . ' — ' . $l->getNom(),
                    'label' => 'Localisation',
                ])
                ->add('rangement', EntityType::class, [
                    'class' => StockRangement::class,
                    'query_builder' => fn ($r) => $r->createQueryBuilder('g')->join('g.localisation', 'l')->andWhere('g.actif = true')->orderBy('l.code')->addOrderBy('g.code'),
                    'choice_filter' => fn (?StockRangement $g) => null === $g || $this->isGranted('STOCK_MODIFIER', $g),
                    'choice_label' => fn (StockRangement $g) => $g->getLocalisation()?->getCode() . ' / ' . $g->getCode(),
                    'required' => false,
                    'placeholder' => '(aucun)',
                    'label' => 'Rangement',
                ]);
        }

        return $builder
            ->add('sousRangement', TextType::class, ['required' => false, 'label' => 'Sous-rangement'])
            ->add('etat', ChoiceType::class, ['choices' => self::ETATS, 'label' => 'État'])
            ->add('proprietaire', TextType::class, ['label' => 'Propriétaire', 'constraints' => [new Assert\NotBlank()]])
            ->add('nombre', IntegerType::class, ['label' => 'Quantité', 'constraints' => [new Assert\PositiveOrZero()]])
            ->add('unite', ChoiceType::class, ['choices' => self::UNITES, 'label' => 'Unité'])
            ->add('empruntable', CheckboxType::class, ['required' => false, 'label' => 'Empruntable'])
            ->add('commentaire', TextareaType::class, ['required' => false, 'label' => 'Commentaire'])
            ->add('tags', EntityType::class, [
                'class' => StockTag::class,
                'query_builder' => fn ($r) => $r->createQueryBuilder('t')->andWhere('t.actif = true')->orderBy('t.nom'),
                'choice_label' => 'nom',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'label' => 'Étiquettes (existantes uniquement)',
            ]);
    }

    private function avertirNomenclature(StockObjet $objet): void
    {
        $message = $this->objets->verifierNomenclature((string) $objet->getNumero(), $objet->getLocalisation(), $objet->getRangement());
        if (null !== $message) {
            $this->addFlash('warning', $message);
        }
    }
}
