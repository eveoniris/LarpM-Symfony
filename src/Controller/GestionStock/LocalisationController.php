<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockLocalisation;
use App\Entity\StockLocalisationResponsable;
use App\Entity\User;
use App\Service\StockAcces;
use App\Service\StockLocalisationService;
use App\Service\StockResponsableService;
use App\Twig\StockExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('STOCK_LOGISTIQUE')]
#[Route('/gestion-stock/localisations')]
class LocalisationController extends GestionStockController
{
    public function __construct(
        private readonly StockLocalisationService $localisations,
        private readonly StockResponsableService $responsables,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'gestion_stock.localisation.liste', methods: ['GET'])]
    public function liste(): Response
    {
        return $this->afficher('localisation/liste.twig', [
            'localisations' => $this->entityManager->getRepository(StockLocalisation::class)->findBy([], ['code' => 'ASC']),
        ]);
    }

    #[IsGranted('STOCK_ADMIN')]
    #[Route('/nouvelle', name: 'gestion_stock.localisation.nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        $form = $this->formulaireLocalisation(['actif' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            $creee = null;
            $reussi = $this->executer(function () use ($d, &$creee): void {
                $creee = $this->localisations->creer((string) $d['nom'], (string) $d['code'], $d['description'], (bool) $d['actif']);
            }, 'Localisation créée.');
            if ($reussi && null !== $creee) {
                return $this->redirectToRoute('gestion_stock.localisation.fiche', ['id' => $creee->getId()], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Nouvelle localisation',
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.localisation.liste'),
            'aide' => 'Le code est mis en majuscules automatiquement (lettres, chiffres, - et _ ; 20 caractères maximum). Il ne pourra plus être modifié ensuite.',
        ]);
    }

    #[Route('/{id<\d+>}', name: 'gestion_stock.localisation.fiche', methods: ['GET'])]
    public function fiche(int $id): Response
    {
        $localisation = $this->charger(StockLocalisation::class, $id);

        return $this->afficher('localisation/fiche.twig', [
            'localisation' => $localisation,
        ]);
    }

    #[IsGranted('STOCK_ADMIN')]
    #[Route('/{id<\d+>}/modifier', name: 'gestion_stock.localisation.modifier', methods: ['GET', 'POST'])]
    public function modifier(Request $request, int $id): Response
    {
        $localisation = $this->charger(StockLocalisation::class, $id);
        $form = $this->formulaireLocalisation([
            'nom' => $localisation->getNom(),
            'code' => $localisation->getCode(),
            'description' => $localisation->getDescription(),
            'actif' => $localisation->isActif(),
        ], codeFige: true);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            if ($this->executer(fn () => $this->localisations->modifier($localisation, (string) $d['nom'], $d['description'], (bool) $d['actif']), 'Localisation modifiée.')) {
                return $this->redirectToRoute('gestion_stock.localisation.fiche', ['id' => $id], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Modifier la localisation ' . $localisation->getCode(),
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.localisation.fiche', ['id' => $id]),
            'aide' => 'Le code ne se modifie pas : le rôle des responsables (' . StockAcces::roleDeLocalisation((string) $localisation->getCode()) . ') en dépend.',
            'supprimer' => [
                'action' => $this->generateUrl('gestion_stock.localisation.supprimer', ['id' => $id]),
                'jeton' => 'gs_suppr_loc' . $id,
                'libelle' => 'Supprimer cette localisation',
                'confirmation' => 'Supprimer définitivement la localisation « ' . $localisation->getCode() . ' » ?',
                'aide' => 'La suppression n’est possible que pour une localisation vide : sans objet, sans rangement et sans historique de mouvement. Sinon, décochez « Actif ». Le rôle de cette localisation sera retiré aux comptes qui le portent.',
            ],
        ]);
    }

    #[IsGranted('STOCK_ADMIN')]
    #[Route('/{id<\d+>}/supprimer', name: 'gestion_stock.localisation.supprimer', methods: ['POST'])]
    public function supprimer(Request $request, int $id): Response
    {
        $localisation = $this->charger(StockLocalisation::class, $id);

        if (!$this->isCsrfTokenValid('gs_suppr_loc' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');

            return $this->redirectToRoute('gestion_stock.localisation.modifier', ['id' => $id], 303);
        }

        $code = $localisation->getCode();
        $comptes = 0;
        $reussi = $this->executer(
            function () use ($localisation, &$comptes): void {
                $comptes = $this->localisations->supprimer($localisation);
            },
            'Localisation « ' . $code . ' » supprimée.',
        );
        if ($reussi) {
            if ($comptes > 0) {
                $this->addFlash('info', sprintf('Le rôle de cette localisation a été retiré à %d compte(s).', $comptes));
            }

            return $this->redirectToRoute('gestion_stock.localisation.liste', [], 303);
        }

        return $this->redirectToRoute('gestion_stock.localisation.modifier', ['id' => $id], 303);
    }

    #[IsGranted('STOCK_ADMIN')]
    #[Route('/{id<\d+>}/responsables/ajouter', name: 'gestion_stock.responsable.ajouter', methods: ['GET', 'POST'])]
    public function ajouterResponsable(Request $request, int $id): Response
    {
        $localisation = $this->charger(StockLocalisation::class, $id);
        $form = $this
            ->createFormBuilder()
            ->add('utilisateur', EntityType::class, ['class' => User::class, 'choice_label' => fn (User $u) => StockExtension::libelleUtilisateur($u), 'label' => 'Responsable'])
            ->add('enregistrer', SubmitType::class, ['label' => 'Ajouter'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $utilisateur = $form->get('utilisateur')->getData();
            if ($this->executer(fn () => $this->responsables->affecter($localisation, $utilisateur), 'Responsable ajouté.')) {
                return $this->redirectToRoute('gestion_stock.localisation.fiche', ['id' => $id], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Ajouter un responsable à ' . $localisation->getCode(),
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.localisation.fiche', ['id' => $id]),
            'aide' =>
                'Cette liste est indicative : elle ne donne aucun droit. Pour les droits, attribuez au compte le rôle '
                    . StockAcces::roleDeLocalisation((string) $localisation->getCode())
                    . ' (page de l’utilisateur). Une localisation peut avoir plusieurs responsables.',
        ]);
    }

    #[IsGranted('STOCK_ADMIN')]
    #[Route('/responsables/{id<\d+>}/bascule', name: 'gestion_stock.responsable.bascule', methods: ['POST'])]
    public function basculerResponsable(Request $request, int $id): Response
    {
        $association = $this->charger(StockLocalisationResponsable::class, $id);
        $retour = $this->redirectToRoute('gestion_stock.localisation.fiche', ['id' => $association->getLocalisation()?->getId()], 303);

        if (!$this->isCsrfTokenValid('gs_resp' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');

            return $retour;
        }

        $nouvelEtat = !$association->isActif();
        $this->executer(fn () => $this->responsables->definirActif($association, $nouvelEtat), $nouvelEtat ? 'Responsable réactivé.' : 'Responsable désactivé.');

        return $this->rechargerSiNecessaire($request) ?? $retour;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    private function formulaireLocalisation(array $donnees, bool $codeFige = false): FormInterface
    {
        return $this
            ->createFormBuilder($donnees)
            ->add('nom', TextType::class, ['label' => 'Nom', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 100)]])
            ->add('code', TextType::class, ['label' => 'Code', 'disabled' => $codeFige, 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 20)]])
            ->add('description', TextareaType::class, ['required' => false, 'label' => 'Description'])
            ->add('actif', CheckboxType::class, ['required' => false, 'label' => 'Actif'])
            ->add('enregistrer', SubmitType::class, ['label' => 'Enregistrer'])
            ->getForm();
    }
}
