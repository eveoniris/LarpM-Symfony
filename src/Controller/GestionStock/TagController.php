<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Entity\StockTag;
use App\Repository\StockTagRepository;
use App\Service\StockRechercheService;
use App\Service\StockTagService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('STOCK_LIRE')]
#[Route('/gestion-stock/etiquettes')]
class TagController extends GestionStockController
{
    public function __construct(
        private readonly StockTagService $tags,
        private readonly EntityManagerInterface $entityManager,
        private readonly StockTagRepository $depot,
    ) {
    }

    #[Route('', name: 'gestion_stock.tag.liste', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $nombres = [];
        foreach ($this->entityManager->createQuery('SELECT t.id AS id, COUNT(o.id) AS n FROM ' . StockTag::class . ' t LEFT JOIN t.stockObjets o GROUP BY t.id')->getArrayResult() as $ligne) {
            $nombres[(int) $ligne['id']] = (int) $ligne['n'];
        }

        $tags = $this->depot->parFamille(activesSeulement: false);
        $parPage = $this->lignesParPage($request, StockRechercheService::TAILLES_ETIQUETTES);
        $pages = max(1, (int) ceil(\count($tags) / $parPage));
        $page = min($this->numeroPage($request), $pages);
        $query = $request->query->all();
        unset($query['page']);

        return $this->afficher('tag/liste.twig', [
            'tags' => \array_slice($tags, ($page - 1) * $parPage, $parPage),
            'nombres' => $nombres,
            'resultat' => ['total' => \count($tags), 'page' => $page, 'pages' => $pages, 'parPage' => $parPage],
            'tailles' => StockRechercheService::TAILLES_ETIQUETTES,
            'query' => $query,
            'route' => 'gestion_stock.tag.liste',
            'routeParams' => [],
        ]);
    }

    #[IsGranted('STOCK_ADMIN')]
    #[Route('/nouvelle', name: 'gestion_stock.tag.nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        $form = $this->formulaire(['actif' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            if ($this->executer(fn () => $this->tags->creer((string) $d['nom'], $d['description'], (bool) $d['actif'], $d['nouvelleFamille'] ?? $d['famille']), 'Étiquette créée.')) {
                return $this->redirectToRoute('gestion_stock.tag.liste', [], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Nouvelle étiquette',
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.tag.liste'),
            'aide' => 'Les étiquettes se créent ici uniquement : dans les fiches objets, on ne peut choisir que des étiquettes existantes.',
        ]);
    }

    #[IsGranted('STOCK_ADMIN')]
    #[Route('/{id<\d+>}/modifier', name: 'gestion_stock.tag.modifier', methods: ['GET', 'POST'])]
    public function modifier(Request $request, int $id): Response
    {
        $tag = $this->charger(StockTag::class, $id);
        $form = $this->formulaire(['nom' => $tag->getNom(), 'famille' => $tag->getFamille(), 'description' => $tag->getDescription(), 'actif' => $tag->isActif()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $d = $form->getData();
            if ($this->executer(fn () => $this->tags->modifier($tag, (string) $d['nom'], $d['description'], (bool) $d['actif'], $d['nouvelleFamille'] ?? $d['famille']), 'Étiquette modifiée.')) {
                return $this->redirectToRoute('gestion_stock.tag.liste', [], 303);
            }

            if ($reponse = $this->rechargerSiNecessaire($request)) {
                return $reponse;
            }
        }

        return $this->afficher('formulaire.twig', [
            'titre' => 'Modifier l’étiquette « ' . $tag->getNom() . ' »',
            'form' => $form->createView(),
            'retour' => $this->generateUrl('gestion_stock.tag.liste'),
            'aide' => null,
            'supprimer' => [
                'action' => $this->generateUrl('gestion_stock.tag.supprimer', ['id' => $id]),
                'jeton' => 'gs_suppr_tag' . $id,
                'libelle' => 'Supprimer cette étiquette',
                'confirmation' => 'Supprimer définitivement l’étiquette « ' . $tag->getNom() . ' » ?',
                'aide' => 'La suppression n’est possible que si aucun objet n’utilise l’étiquette. Sinon, décochez « Active ».',
            ],
        ]);
    }

    #[IsGranted('STOCK_ADMIN')]
    #[Route('/{id<\d+>}/supprimer', name: 'gestion_stock.tag.supprimer', methods: ['POST'])]
    public function supprimer(Request $request, int $id): Response
    {
        $tag = $this->charger(StockTag::class, $id);

        if (!$this->isCsrfTokenValid('gs_suppr_tag' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');

            return $this->redirectToRoute('gestion_stock.tag.modifier', ['id' => $id], 303);
        }

        $nom = $tag->getNom();
        if ($this->executer(fn () => $this->tags->supprimer($tag), 'Étiquette « ' . $nom . ' » supprimée.')) {
            return $this->redirectToRoute('gestion_stock.tag.liste', [], 303);
        }

        return $this->redirectToRoute('gestion_stock.tag.modifier', ['id' => $id], 303);
    }

    /**
     * @param array<string, mixed> $donnees
     */
    private function formulaire(array $donnees): FormInterface
    {
        $familles = $this->depot->familles();

        return $this
            ->createFormBuilder($donnees)
            ->add('famille', ChoiceType::class, ['required' => false, 'label' => 'Famille', 'placeholder' => '(sans famille)', 'choices' => array_combine($familles, $familles)])
            ->add('nouvelleFamille', TextType::class, [
                'required' => false,
                'label' => 'Ou nouvelle famille',
                'help' => 'À remplir seulement si la famille n’est pas dans la liste.',
                'constraints' => [new Assert\Length(max: 50)],
            ])
            ->add('nom', TextType::class, ['label' => 'Nom', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 50)]])
            ->add('description', TextareaType::class, ['required' => false, 'label' => 'Description'])
            ->add('actif', CheckboxType::class, ['required' => false, 'label' => 'Active'])
            ->add('enregistrer', SubmitType::class, ['label' => 'Enregistrer'])
            ->getForm();
    }
}
