<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\StockTag;
use App\Repository\StockRangementRepository;
use App\Repository\StockTagRepository;
use App\Service\StockFactureService;
use App\Service\StockObjetService;
use App\Service\StockPersonneService;
use App\Service\StockPhotoService;
use App\Service\StockRechercheService;
use App\Service\StockTransfertService;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('STOCK_LIRE')]
#[Route('/gestion-stock/objets')]
class ObjetController extends GestionStockController
{
    /** Titres intercalés dans le formulaire, avant le champ indiqué. */
    private const SECTIONS = ['largeur' => 'Caractéristiques (facultatif)', 'photo' => 'Photo (facultatif)', 'dateAchat' => 'Achat (facultatif)'];
    private const NATURES = ['HRP' => 'HRP', 'RP' => 'RP', 'ODJ' => 'ODJ'];
    private const ETATS = ['Bon état' => 'Bon état', 'Abîmé réparable' => 'Abîmé réparable', 'Vendu' => 'Vendu', 'Détruit' => 'Détruit', 'Perdu' => 'Perdu'];
    private const STATUTS = ['En stock' => 'En stock', 'Emprunté' => 'Emprunté', 'Hors stock' => 'Hors stock'];
    private const UNITES = ['U' => 'U', 'Litre' => 'Litre', 'Kg' => 'Kg', 'Centimètre' => 'Centimètre'];

    public function __construct(
        private readonly StockObjetService $objets,
        private readonly StockRechercheService $recherche,
        private readonly StockTransfertService $transferts,
        private readonly StockPhotoService $photos,
        private readonly StockFactureService $factures,
        private readonly StockPersonneService $personnes,
        private readonly StockTagRepository $etiquettes,
    ) {
    }

    #[Route('', name: 'gestion_stock.objet.liste', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $form = $this
            ->createFormBuilder(null, ['method' => 'GET', 'csrf_protection' => false, 'allow_extra_fields' => true])
            ->add('q', SearchType::class, ['required' => false, 'label' => 'Recherche'])
            ->add('localisation', EntityType::class, [
                'class' => StockLocalisation::class,
                'choice_label' => fn (StockLocalisation $l) => $l->getCode() . ' — ' . $l->getNom(),
                'required' => false,
                'placeholder' => 'Toutes',
                'label' => 'Localisation',
            ])
            ->add('rangement', EntityType::class, ['required' => false, 'placeholder' => 'Tous', 'label' => 'Rangement'] + $this->listeRangements(filtre: true))
            ->add('tag', EntityType::class, [
                'class' => StockTag::class,
                'choices' => $this->etiquettes->parFamille(activesSeulement: false),
                'group_by' => $this->famille(...),
                'choice_label' => 'nom',
                'required' => false,
                'placeholder' => 'Toutes',
                'label' => 'Étiquette',
            ])
            ->add('nature', ChoiceType::class, ['choices' => self::NATURES, 'required' => false, 'placeholder' => 'Toutes', 'label' => 'Nature'])
            ->add('etat', ChoiceType::class, ['choices' => self::ETATS, 'required' => false, 'placeholder' => 'Tous', 'label' => 'État'])
            ->add('statut', ChoiceType::class, ['choices' => self::STATUTS, 'required' => false, 'placeholder' => 'Tous', 'label' => 'Statut'])
            ->add('filtrer', SubmitType::class, ['label' => 'Filtrer'])
            ->getForm();
        $form->handleRequest($request);
        $filtres = $form->isSubmitted() ? (array) $form->getData() : [];

        $resultat = $this->recherche->rechercherObjets($filtres, $this->numeroPage($request));
        $query = $request->query->all();
        unset($query['page']);
        $photos = [];
        foreach ($resultat['lignes'] as ['objet' => $objet]) {
            if (null !== $this->photos->chemin($objet)) {
                $photos[] = $objet->getId();
            }
        }

        return $this->afficher('objet/liste.twig', [
            'photos' => $photos,
            'form' => $form->createView(),
            'resultat' => $resultat,
            'query' => $query,
            'route' => 'gestion_stock.objet.liste',
            'routeParams' => [],
        ]);
    }

    #[IsGranted('STOCK_LOGISTIQUE')]
    #[Route('/nouveau', name: 'gestion_stock.objet.nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        $form = $this
            ->ajouterComplements($this->formulaireObjet($this->createFormBuilder([
                'nombre' => 1,
                'unite' => 'U',
                'etat' => 'Bon état',
                'nature' => 'HRP',
                'empruntable' => true,
                'typeAchat' => 'Neuf',
            ]), true))
            ->add('enregistrer', SubmitType::class, ['label' => 'Créer l’objet'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $donnees = $form->getData();
            $tags = $this->etiquettesChoisies($donnees);
            $objet = null;
            $reussi = $this->executer(function () use ($donnees, $tags, &$objet): void {
                if (!$this->isGranted('STOCK_MODIFIER', $donnees['localisation'])) {
                    throw new \LogicException('Vous n’avez pas le droit de créer un objet dans cette localisation : elle n’est pas sous votre responsabilité.');
                }
                $objet = $this->objets->creer($donnees, $tags);
            });
            if ($reussi && null !== $objet) {
                $this->addFlash('success', 'Objet créé avec le numéro ' . $objet->getNumero() . '.');
                $this->enregistrerFichiers($objet, $donnees);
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
            'aide' => 'Choisissez d’abord le type d’objet, la localisation et le rangement : le numéro d’inventaire se remplit tout seul. Les étiquettes proposées sont celles qui existent déjà.',
            'numeroAuto' => true,
            'rangements' => true,
            'sections' => self::SECTIONS,
            'datalist' => ['id' => 'gs-personnes', 'valeurs' => $this->personnes->suggestions()],
        ]);
    }

    /**
     * Prochain numéro d'inventaire, affiché pendant la saisie d'un nouvel objet.
     */
    #[IsGranted('STOCK_LOGISTIQUE')]
    #[Route('/numero', name: 'gestion_stock.objet.numero', methods: ['GET'])]
    public function numero(Request $request): JsonResponse
    {
        $rangement = $request->query->getInt('rangement');

        try {
            $numero = $this->objets->prochainNumero(
                $request->query->getString('famille'),
                $this->charger(StockLocalisation::class, $request->query->getInt('localisation')),
                0 === $rangement ? null : $this->charger(StockRangement::class, $rangement),
            );
        } catch (\InvalidArgumentException) {
            $numero = '';
        }

        return $this->json(['numero' => $numero]);
    }

    #[Route('/{id<\d+>}', name: 'gestion_stock.objet.fiche', methods: ['GET'])]
    public function fiche(Request $request, int $id): Response
    {
        $objet = $this->charger(StockObjet::class, $id);

        return $this->afficher('objet/fiche.twig', [
            'objet' => $objet,
            'quantites' => $this->recherche->quantitesObjet($objet),
            'historique' => $this->isGranted('STOCK_LOGISTIQUE') ? $this->recherche->historiqueObjet($objet) : null,
            'photo' => null !== $this->photos->chemin($objet),
            'facture' => null !== $this->factures->chemin($objet),
            'responsableAchat' => $this->nomResponsableAchat($objet),
        ]);
    }

    #[Route('/{id<\d+>}/modifier', name: 'gestion_stock.objet.modifier', methods: ['GET', 'POST'])]
    public function modifier(Request $request, int $id): Response
    {
        $objet = $this->charger(StockObjet::class, $id);
        $this->denyAccessUnlessGranted('STOCK_MODIFIER', $objet);
        $form = $this
            ->ajouterComplements($this->formulaireObjet($this->createFormBuilder([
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
                'tags' => $objet
                    ->getTags()
                    ->filter(static fn (StockTag $tag): bool => !$tag->estMatiere())
                    ->toArray(),
                'matiere' => $objet->getTags()->findFirst(static fn (int $cle, StockTag $tag): bool => $tag->estMatiere()),
                'largeur' => $objet->getLargeur(),
                'longueur' => $objet->getLongueur(),
                'hauteur' => $objet->getHauteur(),
                'masse' => $objet->getMasse(),
                'couleur' => $objet->getCouleur(),
                'dateAchat' => $objet->getDateAchat(),
                'typeAchat' => $objet->getTypeAchat() ?? 'Neuf',
                'dureeGarantie' => $objet->getDureeGarantie(),
                'prixAchat' => $objet->getPrixAchat(),
                'responsableAchat' => $this->nomResponsableAchat($objet),
            ]), false)->add('statut', ChoiceType::class, ['choices' => self::STATUTS, 'label' => 'Statut']), $objet)
            ->add('enregistrer', SubmitType::class, ['label' => 'Enregistrer'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $donnees = $form->getData();
            $tags = $this->etiquettesChoisies($donnees);
            unset($donnees['tags'], $donnees['matiere']);
            $fichierChange = isset($donnees['photo']) || isset($donnees['facture']) || ($donnees['supprimerPhoto'] ?? false) || ($donnees['supprimerFacture'] ?? false);
            if ($this->executer(fn () => $this->objets->modifier($objet, $donnees, $tags, $fichierChange), 'Objet modifié.')) {
                $this->enregistrerFichiers($objet, $donnees);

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
            'sections' => self::SECTIONS,
            'datalist' => ['id' => 'gs-personnes', 'valeurs' => $this->personnes->suggestions()],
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
            ->add('rangement', EntityType::class, ['label' => 'Rangement de destination'] + $this->listeRangements())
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
            'rangements' => true,
        ]);
    }

    private function formulaireObjet(FormBuilderInterface $builder, bool $creation): FormBuilderInterface
    {
        if ($creation) {
            $builder
                ->add('famille', ChoiceType::class, [
                    'label' => 'Type d’objet',
                    'expanded' => true,
                    'choices' => array_combine(array_keys(StockObjetService::FAMILLES), array_keys(StockObjetService::FAMILLES)),
                    'choice_label' => static fn (string $code): string => $code . ' : ' . StockObjetService::FAMILLES[$code],
                    'constraints' => [new Assert\NotBlank(message: 'Choisissez le type d’objet.')],
                ])
                ->add('localisation', EntityType::class, [
                    'class' => StockLocalisation::class,
                    'query_builder' => fn ($r) => $r->createQueryBuilder('l')->andWhere('l.actif = true')->orderBy('l.code'),
                    'choice_filter' => fn (?StockLocalisation $l) => null === $l || $this->isGranted('STOCK_MODIFIER', $l),
                    'choice_label' => fn (StockLocalisation $l) => $l->getCode() . ' — ' . $l->getNom(),
                    'label' => 'Localisation',
                ])
                ->add('rangement', EntityType::class, [
                    'choice_filter' => fn (?StockRangement $r) => null === $r || $this->isGranted('STOCK_MODIFIER', $r),
                    'label' => 'Rangement',
                ] + $this->listeRangements())
                ->add('numero', TextType::class, [
                    'required' => false,
                    'label' => 'Numéro d’inventaire',
                    'help' => 'Rempli automatiquement (type, localisation, rangement, puis numéro suivant). Vous pouvez le modifier.',
                    'attr' => ['autocomplete' => 'off', 'maxlength' => 45],
                    'constraints' => [new Assert\Length(max: 45)],
                ]);
        } else {
            $builder->add('numero', TextType::class, ['label' => 'Numéro d’inventaire', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 45)]]);
        }

        $builder
            ->add('nom', TextType::class, ['label' => 'Nom', 'constraints' => [new Assert\NotBlank()]])
            ->add('nature', ChoiceType::class, ['choices' => self::NATURES, 'label' => 'Nature'])
            ->add('description', TextareaType::class, ['required' => false, 'label' => 'Description']);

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
                'choices' => $this->etiquettesActives(matieres: false),
                'group_by' => $this->famille(...),
                'choice_label' => 'nom',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'label' => 'Étiquettes (existantes uniquement)',
            ]);
    }

    /**
     * Options communes aux listes de rangements. Le gabarit _rangements.twig n'y laisse que ceux de la localisation choisie.
     *
     * @return array<string, mixed>
     */
    private function listeRangements(bool $filtre = false): array
    {
        return [
            'class' => StockRangement::class,
            'query_builder' => static fn (StockRangementRepository $depot): QueryBuilder => $depot->pourListe(inactifs: $filtre),
            'choice_label' => static function (StockRangement $r) use ($filtre): string {
                if ($r->estHorsRangement()) {
                    return ($filtre ? $r->getLocalisation()?->getCode() . ' / ' : '') . '(aucun) Hors rangement NA';
                }
                $resume = $r->getResume();

                return $r->getLocalisation()?->getCode() . ' / ' . $r->getCode() . ('' === $resume ? '' : ' — ' . $resume);
            },
            'choice_attr' => static fn (StockRangement $r): array => ['data-localisation' => (string) $r->getLocalisation()?->getId()],
        ];
    }

    private function famille(StockTag $tag): string
    {
        return $tag->getFamille() ?? 'Sans famille';
    }

    /**
     * Caractéristiques et achat, tous facultatifs.
     */
    private function ajouterComplements(FormBuilderInterface $builder, ?StockObjet $objet = null): FormBuilderInterface
    {
        foreach (['largeur' => 'Largeur (cm)', 'longueur' => 'Longueur (cm)', 'hauteur' => 'Hauteur (cm)'] as $nom => $libelle) {
            $builder->add($nom, NumberType::class, [
                'required' => false,
                'label' => $libelle,
                'html5' => true,
                'input' => 'string',
                'scale' => 1,
                'attr' => ['min' => 0, 'step' => '0.1'],
                'constraints' => [new Assert\Range(min: 0, max: 999_999)],
            ]);
        }

        $builder
            ->add('masse', NumberType::class, [
                'required' => false,
                'label' => 'Masse (kg)',
                'html5' => true,
                'input' => 'string',
                'scale' => 3,
                'attr' => ['min' => 0, 'step' => '0.001'],
                'constraints' => [new Assert\Range(min: 0, max: 99_999)],
            ])
            ->add('couleur', ChoiceType::class, [
                'required' => false,
                'label' => 'Couleur',
                'placeholder' => '(non renseignée)',
                'choices' => array_combine(StockObjet::COULEURS, StockObjet::COULEURS),
            ])
            ->add('matiere', EntityType::class, [
                'class' => StockTag::class,
                'choices' => $this->etiquettesActives(matieres: true),
                'choice_label' => 'nom',
                'required' => false,
                'placeholder' => '(non renseignée)',
                'label' => 'Matière',
            ])
            ->add('photo', FileType::class, [
                'required' => false,
                'label' => null === $objet?->getPhoto() ? 'Ajouter une photo' : 'Remplacer la photo',
                'help_html' => true,
                'help' => 'JPEG, PNG ou WebP, 10 Mo au maximum.' . (null === $objet?->getPhoto() ? '' : $this->lienFichier('photo', $objet)),
                'attr' => ['accept' => implode(',', array_keys(StockPhotoService::TYPES))],
                'constraints' => [new Assert\File(
                    maxSize: StockPhotoService::TAILLE_MAX,
                    mimeTypes: array_keys(StockPhotoService::TYPES),
                    mimeTypesMessage: 'Format non accepté : envoyez une photo JPEG, PNG ou WebP.',
                )],
            ]);
        if (null !== $objet?->getPhoto()) {
            $builder->add('supprimerPhoto', CheckboxType::class, ['required' => false, 'label' => 'Supprimer la photo enregistrée']);
        }

        $builder
            ->add('dateAchat', DateType::class, [
                'required' => false,
                'label' => 'Date d’achat',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new Assert\LessThanOrEqual('today', message: 'La date d’achat ne peut pas être dans le futur.')],
            ])
            ->add('typeAchat', ChoiceType::class, ['label' => 'Type d’achat', 'expanded' => true, 'choices' => StockObjet::TYPES_ACHAT])
            ->add('dureeGarantie', IntegerType::class, [
                'required' => false,
                'label' => 'Durée de la garantie (en mois)',
                'attr' => ['min' => 0],
                'constraints' => [new Assert\Range(min: 0, max: 1200)],
            ])
            ->add('prixAchat', NumberType::class, [
                'required' => false,
                'label' => 'Prix d’achat (€)',
                'html5' => true,
                'input' => 'string',
                'scale' => 2,
                'attr' => ['min' => 0, 'step' => '0.01'],
                'constraints' => [new Assert\Range(min: 0, max: 9_999_999)],
            ])
            ->add('responsableAchat', TextType::class, [
                'required' => false,
                'label' => 'Responsable de l’achat ou de l’objet (prénom et nom)',
                'help' => 'Saisie libre. Si le nom est celui d’un utilisateur du site, son compte est reconnu.',
                'attr' => ['list' => 'gs-personnes', 'autocomplete' => 'off', 'maxlength' => 150],
                'constraints' => [new Assert\Length(max: 150)],
            ])
            ->add('facture', FileType::class, [
                'required' => false,
                'label' => null === $objet?->getFacture() ? 'Ajouter la facture' : 'Remplacer la facture',
                'help_html' => true,
                'help' => 'PDF ou photo (JPEG, PNG, WebP), 10 Mo au maximum.' . (null === $objet?->getFacture() ? '' : $this->lienFichier('facture', $objet)),
                'attr' => ['accept' => implode(',', array_keys(StockFactureService::TYPES))],
                'constraints' => [new Assert\File(
                    maxSize: StockFactureService::TAILLE_MAX,
                    mimeTypes: array_keys(StockFactureService::TYPES),
                    mimeTypesMessage: 'Format non accepté : envoyez la facture en PDF, JPEG, PNG ou WebP.',
                )],
            ]);

        if (null !== $objet?->getFacture()) {
            $builder->add('supprimerFacture', CheckboxType::class, ['required' => false, 'label' => 'Supprimer la facture enregistrée']);
        }

        return $builder;
    }

    /**
     * @return list<StockTag>
     */
    private function etiquettesActives(bool $matieres): array
    {
        return array_values(array_filter($this->etiquettes->parFamille(activesSeulement: true), static fn (StockTag $tag): bool => $matieres === $tag->estMatiere()));
    }

    /**
     * Étiquettes cochées, et matière choisie dans la liste (c'est aussi une étiquette).
     *
     * @param array<string, mixed> $donnees
     *
     * @return list<int>
     */
    private function etiquettesChoisies(array $donnees): array
    {
        $ids = [];
        foreach ($donnees['tags'] ?? [] as $tag) {
            $ids[] = (int) $tag->getId();
        }

        $matiere = $donnees['matiere'] ?? null;
        if ($matiere instanceof StockTag) {
            $ids[] = (int) $matiere->getId();
        }

        return $ids;
    }

    /**
     * Photo et facture choisies (ou à supprimer) dans le formulaire : un nouveau fichier l'emporte sur la
     * suppression. L'objet est déjà enregistré : si un fichier est illisible, un message le dit et le reste de la saisie
     * n'est pas perdu.
     *
     * @param array<string, mixed> $donnees
     */
    private function enregistrerFichiers(StockObjet $objet, array $donnees): void
    {
        $photo = $donnees['photo'] ?? null;
        if ($photo instanceof UploadedFile) {
            $this->executer(fn () => $this->photos->enregistrer($objet, $photo));
        } elseif (true === ($donnees['supprimerPhoto'] ?? false)) {
            $this->executer(fn () => $this->photos->supprimer($objet));
        }

        $facture = $donnees['facture'] ?? null;
        if ($facture instanceof UploadedFile) {
            $this->executer(fn () => $this->factures->enregistrer($objet, $facture));
        } elseif (true === ($donnees['supprimerFacture'] ?? false)) {
            $this->executer(fn () => $this->factures->supprimer($objet));
        }
    }

    /**
     * Aide affichée sous le champ quand un fichier est déjà enregistré.
     */
    private function lienFichier(string $type, StockObjet $objet): string
    {
        $url = $this->generateUrl('gestion_stock.objet.' . $type, ['id' => $objet->getId()]);

        return ' <a href="' . htmlspecialchars($url) . '" target="_blank" rel="noopener">Voir la ' . $type . ' actuelle</a> (gardée si vous ne choisissez rien).';
    }

    private function nomResponsableAchat(StockObjet $objet): ?string
    {
        $compte = $objet->getResponsableAchat();

        return null === $compte ? $objet->getResponsableAchatNom() : StockPersonneService::nom($compte);
    }

    private function avertirNomenclature(StockObjet $objet): void
    {
        $message = $this->objets->verifierNomenclature((string) $objet->getNumero(), $objet->getLocalisation(), $objet->getRangement());
        if (null !== $message) {
            $this->addFlash('warning', $message);
        }
    }
}
