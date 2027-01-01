<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockEmprunt;
use App\Entity\StockEmpruntObjet;
use App\Entity\User;
use App\Service\StockDossierService;
use App\Twig\StockExtension;
use App\Service\StockPersonneService;
use App\Service\StockRechercheService;
use App\Service\StockRetourService;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('STOCK_LOGISTIQUE')]
#[Route('/gestion-stock/dossiers')]
class EmpruntController extends GestionStockController
{
    private const EMPLACEMENTS = 8;
    private const ETATS_RETOUR = ['Bon état', 'Abîmé réparable', 'Vendu', 'Détruit', 'Perdu'];

    public function __construct(
        private readonly StockDossierService $dossiers,
        private readonly StockRechercheService $recherche,
        private readonly StockRetourService $retours,
        private readonly StockPersonneService $personnes,
    ) {
    }

    #[Route('', name: 'gestion_stock.emprunt.liste', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $statut = (string) $request->query->get('statut', '');
        $texte = (string) $request->query->get('q', '');
        $query = $request->query->all();
        unset($query['page']);

        return $this->afficher('emprunt/liste.twig', [
            'resultat' => $this->recherche->rechercherDossiers($statut, $texte, $this->numeroPage($request)),
            'statut' => $statut,
            'texte' => $texte,
            'statuts' => array_merge(['Demandé', 'Refusé', 'Annulé'], StockDossierService::STATUTS_MODIFIABLES),
            'query' => $query,
            'route' => 'gestion_stock.emprunt.liste',
            'routeParams' => [],
        ]);
    }

    #[Route('/nouveau', name: 'gestion_stock.emprunt.nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        $builder = $this->createFormBuilder(['montantCaution' => '0.00']);
        $builder
            ->add('numeroDossier', TextType::class, ['label' => 'Numéro de dossier', 'constraints' => [new Assert\NotBlank()]])
            ->add('nomEmprunteur', TextType::class, [
                'label' => 'Prénom et nom de l’emprunteur',
                'attr' => StockPersonneService::CHAMP,
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 150)],
                'help' => StockPersonneService::AIDE,
            ]);
        $this->champsDossier($builder);
        $this->champsLignes($builder);
        $form = $builder->add('enregistrer', SubmitType::class, ['label' => 'Créer le dossier'])->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            $emprunt = null;
            $reussi = $this->executer(function () use ($d, &$emprunt): void {
                $emprunt = (new StockEmprunt())->setDateEmprunt(new \DateTimeImmutable('today'));
                $emprunteur = $this->personnes->emprunteur($d['nomEmprunteur'], null);
                $emprunt
                    ->setNumeroDossier(trim((string) $d['numeroDossier']))
                    ->setNomEmprunteur($emprunteur['nom'] ?? '')
                    ->setEmprunteur($emprunteur['compte'] ?? null)
                    ->setAdresse($this->texte($d['adresse']))
                    ->setTelephone(trim((string) $d['telephone']))
                    ->setEmail($this->texte($d['email']))
                    ->setPieceIdentite($this->texte($d['pieceIdentite']))
                    ->setRaisonEmprunt(trim((string) $d['raisonEmprunt']))
                    ->setLieuUtilisation(trim((string) $d['lieuUtilisation']))
                    ->setDateRetourPrevue($d['dateRetourPrevue'])
                    ->setMontantCaution((string) ($d['montantCaution'] ?? '0.00'))
                    ->setModePaiementCaution($d['modePaiementCaution'])
                    ->setCommentaire($this->texte($d['commentaire']));
                $lignes = $this->dossiers->lignesDepuisNumeros($this->saisies($d));
                $emprunt = $this->dossiers->creerDossier($emprunt, $this->utilisateur(), $lignes);
            }, 'Dossier créé.');
            if ($reussi && null !== $emprunt) {
                return $this->redirectToRoute('gestion_stock.emprunt.fiche', ['id' => $emprunt->getId()], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Nouveau dossier d’emprunt',
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.emprunt.liste'),
            'aide' => 'Indiquez le numéro exact de chaque objet emprunté et la quantité. Emprunter ne diminue pas le stock physique.',
        ]);
    }

    #[Route('/{id<\d+>}', name: 'gestion_stock.emprunt.fiche', methods: ['GET'])]
    public function fiche(int $id): Response
    {
        return $this->afficher('emprunt/fiche.twig', ['emprunt' => $this->charger(StockEmprunt::class, $id)]);
    }

    #[IsGranted('STOCK_ADMIN')]
    #[Route('/{id<\d+>}/supprimer', name: 'gestion_stock.emprunt.supprimer', methods: ['POST'])]
    public function supprimer(Request $request, int $id): Response
    {
        $emprunt = $this->charger(StockEmprunt::class, $id);
        $numero = $emprunt->getNumeroDossier();

        if (!$this->isCsrfTokenValid('gs_suppr_dossier' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');
        } elseif ($this->executer(fn () => $this->dossiers->supprimer($emprunt), 'Dossier ' . $numero . ' supprimé.')) {
            return $this->redirectToRoute('gestion_stock.emprunt.liste', [], 303);
        }

        return $this->redirectToRoute('gestion_stock.emprunt.fiche', ['id' => $id], 303);
    }

    #[Route('/{id<\d+>}/modifier', name: 'gestion_stock.emprunt.modifier', methods: ['GET', 'POST'])]
    public function modifier(Request $request, int $id): Response
    {
        $emprunt = $this->charger(StockEmprunt::class, $id);
        $builder = $this->createFormBuilder([
            'adresse' => $emprunt->getAdresse(),
            'telephone' => $emprunt->getTelephone(),
            'email' => $emprunt->getEmail(),
            'pieceIdentite' => $emprunt->getPieceIdentite(),
            'raisonEmprunt' => $emprunt->getRaisonEmprunt(),
            'lieuUtilisation' => $emprunt->getLieuUtilisation(),
            'dateRetourPrevue' => $emprunt->getDateRetourPrevue(),
            'montantCaution' => $emprunt->getMontantCaution(),
            'modePaiementCaution' => $emprunt->getModePaiementCaution(),
            'commentaire' => $emprunt->getCommentaire(),
            'montantRetenu' => $emprunt->getMontantRetenu(),
            'statutDossier' => $emprunt->getStatutDossier(),
        ]);
        $this->champsDossier($builder);
        $form = $builder
            ->add('montantRetenu', NumberType::class, ['required' => false, 'input' => 'string', 'scale' => 2, 'label' => 'Montant de caution retenu (€)'])
            ->add('statutDossier', ChoiceType::class, ['choices' => array_combine(StockDossierService::STATUTS_MODIFIABLES, StockDossierService::STATUTS_MODIFIABLES), 'label' => 'Statut du dossier'])
            ->add('enregistrer', SubmitType::class, ['label' => 'Enregistrer'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            $d['montantCaution'] = (string) ($d['montantCaution'] ?? '0.00');
            if ($this->executer(fn () => $this->dossiers->modifier($emprunt, $d), 'Dossier modifié.')) {
                return $this->redirectToRoute('gestion_stock.emprunt.fiche', ['id' => $id], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Modifier le dossier ' . $emprunt->getNumeroDossier(),
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.emprunt.fiche', ['id' => $id]),
            'aide' => 'Un dossier « Litige » n’est jamais clôturé automatiquement. Un dossier clôturé ne peut plus changer de statut.',
        ]);
    }

    #[Route('/{id<\d+>}/responsable-sortie', name: 'gestion_stock.emprunt.responsable', methods: ['GET', 'POST'])]
    public function responsableSortie(Request $request, int $id): Response
    {
        $emprunt = $this->charger(StockEmprunt::class, $id);
        if ('Clôturé' === $emprunt->getStatutDossier()) {
            $this->addFlash('warning', StockDossierService::SORTIE_FIGEE);

            return $this->redirectToRoute('gestion_stock.emprunt.fiche', ['id' => $id], 303);
        }

        $actuel = $emprunt->getResponsableSortieNom() ?? StockExtension::libelleUtilisateur($emprunt->getResponsablePretSortie());
        $form = $this
            ->createFormBuilder(['responsable' => $actuel])
            ->add('responsable', TextType::class, [
                'label' => 'Prénom et nom du responsable de sortie',
                'attr' => StockPersonneService::CHAMP,
                'constraints' => [new Assert\NotBlank(message: 'Indiquez le prénom et le nom du responsable de sortie.'), new Assert\Length(max: 150)],
                'help' => StockPersonneService::AIDE,
            ])
            ->add('enregistrer', SubmitType::class, ['label' => 'Enregistrer le responsable de sortie'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $saisie = (string) $form->getData()['responsable'];
            if ($this->executer(fn () => $this->dossiers->changerResponsableSortie($emprunt, $saisie), 'Responsable de sortie modifié.')) {
                return $this->redirectToRoute('gestion_stock.emprunt.fiche', ['id' => $id], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Responsable de sortie du dossier ' . $emprunt->getNumeroDossier(),
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.emprunt.fiche', ['id' => $id]),
            'aide' => 'Un responsable de sortie doit être présent le jour du retrait des objets. Si une autre personne gère le retrait à votre place, indiquez son prénom et son nom.',
        ]);
    }

    #[Route('/{id<\d+>}/ajouter-objets', name: 'gestion_stock.emprunt.ajouter', methods: ['GET', 'POST'])]
    public function ajouter(Request $request, int $id): Response
    {
        $emprunt = $this->charger(StockEmprunt::class, $id);
        $builder = $this->createFormBuilder();
        $this->champsLignes($builder);
        $form = $builder->add('enregistrer', SubmitType::class, ['label' => 'Ajouter au dossier'])->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            $reussi = $this->executer(function () use ($emprunt, $d): void {
                $this->dossiers->ajouterLignes($emprunt, $this->dossiers->lignesDepuisNumeros($this->saisies($d)));
            }, 'Objets ajoutés au dossier.');
            if ($reussi) {
                return $this->redirectToRoute('gestion_stock.emprunt.fiche', ['id' => $id], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Ajouter des objets au dossier ' . $emprunt->getNumeroDossier(),
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.emprunt.fiche', ['id' => $id]),
            'aide' => 'Un objet déjà présent dans le dossier voit sa quantité augmentée.',
        ]);
    }

    #[Route('/{id<\d+>}/retour', name: 'gestion_stock.emprunt.retour', methods: ['GET', 'POST'])]
    public function retour(Request $request, int $id): Response
    {
        $emprunt = $this->charger(StockEmprunt::class, $id);

        if ('Clôturé' === $emprunt->getStatutDossier()) {
            $this->addFlash('warning', 'Ce dossier est clôturé : aucun retour ne peut plus être enregistré.');

            return $this->redirectToRoute('gestion_stock.emprunt.fiche', ['id' => $id], 303);
        }

        $lignes = [];
        foreach ($emprunt->getStockEmpruntObjets() as $ligne) {
            if ($ligne->getQuantiteRestante() > 0) {
                $lignes[(int) $ligne->getId()] = $ligne;
            }
        }

        $builder = $this->createFormBuilder([
            'responsable' => StockExtension::libelleUtilisateur($this->utilisateur()),
            'modePaiementCaution' => $emprunt->getModePaiementCaution(),
            'montantRetenu' => $emprunt->getMontantRetenu(),
        ]);
        foreach ($lignes as $ligneId => $ligne) {
            // Une seule unité à rendre : une liste suffit. Sinon, une quantité par état.
            if (1 === $ligne->getQuantiteRestante()) {
                $builder->add('etat_' . $ligneId, ChoiceType::class, [
                    'required' => false,
                    'label' => 'État au retour',
                    'placeholder' => '(pas encore rendu)',
                    'choices' => array_combine(self::ETATS_RETOUR, self::ETATS_RETOUR),
                ]);
            } else {
                foreach (self::ETATS_RETOUR as $i => $etat) {
                    $builder->add('q_' . $ligneId . '_' . $i, IntegerType::class, [
                        'required' => false,
                        'label' => $etat,
                        'attr' => ['min' => 0, 'max' => $ligne->getQuantiteRestante()],
                        'constraints' => [new Assert\PositiveOrZero()],
                    ]);
                }
            }
            $builder->add('commentaire_' . $ligneId, TextareaType::class, [
                'required' => false,
                'label' => 'Commentaire sur l’objet',
                'attr' => ['rows' => 2],
                'help' => 'Ajouté à la fiche de l’objet, avec la date du retour.',
            ]);
        }

        $builder->add('responsable', TextType::class, [
            'label' => 'Responsable du retour (prénom et nom)',
            'attr' => StockPersonneService::CHAMP,
            'constraints' => [new Assert\NotBlank(message: 'Indiquez le prénom et le nom du responsable du retour.'), new Assert\Length(max: 150)],
            'help' => 'Vous par défaut. Si une autre personne reçoit les objets, tapez son prénom et son nom.',
        ]);
        // Le montant de la caution est fixé avant la sortie des objets : ici, il est seulement affiché.
        $caution = (float) $emprunt->getMontantCaution();
        if ($caution > 0) {
            $builder
                ->add('modePaiementCaution', ChoiceType::class, [
                    'placeholder' => '(à choisir)',
                    'choices' => array_combine(StockEmprunt::MODES_PAIEMENT, StockEmprunt::MODES_PAIEMENT),
                    'label' => 'Moyen de paiement',
                    'constraints' => [new Assert\NotBlank(message: 'Indiquez le moyen de paiement de la caution.')],
                ])
                ->add('montantRetenu', NumberType::class, [
                    'required' => false,
                    'input' => 'string',
                    'scale' => 2,
                    'html5' => true,
                    'label' => 'Retenue sur la caution (€)',
                    'attr' => ['min' => 0, 'max' => $caution, 'step' => '0.01'],
                    'constraints' => [new Assert\Range(notInRangeMessage: 'La retenue doit être comprise entre 0 et {{ max }} €.', min: 0, max: $caution)],
                    'help' => 'Total retenu pour ce dossier. 0 si toute la caution est rendue. Laissez vide si ce n’est pas encore décidé.',
                ]);
        }

        $form = $builder
            ->add('commentaire', TextareaType::class, ['required' => false, 'label' => 'Commentaire général du retour', 'attr' => ['rows' => 2]])
            ->add('enregistrer', SubmitType::class, ['label' => 'Enregistrer le retour'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            $reussi = $this->executer(fn () => $this->retours->enregistrerRetour(
                $emprunt,
                $this->utilisateur(),
                $this->lignesDuRetour($lignes, $d),
                $this->texte($d['commentaire']),
                $d['responsable'],
                $caution > 0 ? ['modePaiementCaution' => $d['modePaiementCaution'], 'montantRetenu' => $d['montantRetenu']] : [],
            ), 'Retour enregistré.');
            if ($reussi) {
                return $this->redirectToRoute('gestion_stock.emprunt.fiche', ['id' => $id], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('emprunt/retour.twig', [
            'emprunt' => $emprunt,
            'lignes' => $lignes,
            'etats' => self::ETATS_RETOUR,
            'form' => $form->createView(),
        ]);
    }

    /**
     * @param array<int, StockEmpruntObjet> $lignes  lignes du dossier encore à rendre
     * @param array<string, mixed>          $donnees formulaire de retour
     *
     * @return list<array<string, mixed>>
     */
    private function lignesDuRetour(array $lignes, array $donnees): array
    {
        $saisies = [];
        foreach ($lignes as $ligneId => $ligne) {
            $objet = $ligne->getObjet();
            $commentaire = $this->texte($donnees['commentaire_' . $ligneId] ?? null);
            $etatUnique = $donnees['etat_' . $ligneId] ?? null;
            $total = 0;
            foreach (self::ETATS_RETOUR as $i => $etat) {
                $quantite = $etatUnique === $etat ? 1 : (int) ($donnees['q_' . $ligneId . '_' . $i] ?? 0);
                if ($quantite <= 0) {
                    continue;
                }
                // Le commentaire vaut pour l'objet : il n'est transmis qu'une fois.
                $saisies[] = ['empruntObjet' => $ligne, 'quantite' => $quantite, 'etatReception' => $etat, 'commentaire' => 0 === $total ? $commentaire : null];
                $total += $quantite;
            }

            if (0 === $total && null !== $commentaire) {
                throw new \InvalidArgumentException(sprintf('Objet « %s » : indiquez son état au retour pour enregistrer le commentaire.', $objet?->getNumero()));
            }
            if ($total > $ligne->getQuantiteRestante()) {
                throw new \InvalidArgumentException(sprintf('Objet « %s » : %d unité(s) saisies pour %d restante(s).', $objet?->getNumero(), $total, $ligne->getQuantiteRestante()));
            }
        }

        if ([] === $saisies) {
            throw new \InvalidArgumentException('Indiquez l’état d’au moins un objet rendu.');
        }

        return $saisies;
    }

    private function champsDossier(FormBuilderInterface $builder): void
    {
        $builder
            ->add('adresse', TextType::class, ['required' => false, 'label' => 'Adresse'])
            ->add('telephone', TextType::class, ['label' => 'Téléphone', 'constraints' => [new Assert\NotBlank()]])
            ->add('email', TextType::class, ['required' => false, 'label' => 'Email'])
            ->add('pieceIdentite', TextType::class, ['required' => false, 'label' => 'Pièce d’identité (référence)'])
            ->add('raisonEmprunt', TextType::class, ['label' => 'Raison de l’emprunt', 'constraints' => [new Assert\NotBlank()]])
            ->add('lieuUtilisation', TextType::class, ['label' => 'Lieu d’utilisation', 'constraints' => [new Assert\NotBlank()]])
            ->add('dateRetourPrevue', DateType::class, ['widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false, 'label' => 'Date de retour prévue'])
            ->add('montantCaution', NumberType::class, ['input' => 'string', 'scale' => 2, 'label' => 'Montant de la caution (€)'])
            ->add('modePaiementCaution', ChoiceType::class, [
                'choices' => array_combine(StockEmprunt::MODES_PAIEMENT, StockEmprunt::MODES_PAIEMENT),
                'required' => false,
                'placeholder' => '(aucun)',
                'label' => 'Mode de paiement de la caution',
            ])
            ->add('commentaire', TextareaType::class, ['required' => false, 'label' => 'Commentaire']);
    }

    private function champsLignes(FormBuilderInterface $builder): void
    {
        for ($i = 1; $i <= self::EMPLACEMENTS; ++$i) {
            $builder
                ->add('numero' . $i, TextType::class, ['required' => false, 'label' => 'Objet n° ' . $i . ' (numéro d’inventaire)'])
                ->add('quantite' . $i, IntegerType::class, ['required' => false, 'label' => 'Quantité']);
        }
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return list<array{numero: mixed, quantite: mixed}>
     */
    private function saisies(array $donnees): array
    {
        $saisies = [];
        for ($i = 1; $i <= self::EMPLACEMENTS; ++$i) {
            $saisies[] = ['numero' => $donnees['numero' . $i] ?? null, 'quantite' => $donnees['quantite' . $i] ?? null];
        }

        return $saisies;
    }

    private function texte(mixed $valeur): ?string
    {
        $valeur = null === $valeur ? '' : trim((string) $valeur);

        return '' === $valeur ? null : $valeur;
    }
}
