<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Intrigue;
use App\Entity\IntrigueHasDocument;
use App\Entity\IntrigueHasEvenement;
use App\Entity\IntrigueHasGroupe;
use App\Entity\IntrigueHasGroupeSecondaire;
use App\Entity\IntrigueHasLieu;
use App\Entity\IntrigueHasModification;
use App\Entity\IntrigueHasObjectif;
use App\Entity\Relecture;
use App\Form\Intrigue\IntrigueDeleteType;
use App\Form\Intrigue\IntrigueRelectureType;
use App\Form\Intrigue\IntrigueType;
use App\Repository\IntrigueRepository;
use App\Service\PagerService;
use DateTime;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SCENARISTE')]
#[Route('/intrigue', name: 'intrigue.')]
class IntrigueController extends AbstractController
{
    /**
     * Liste de toutes les intrigues.
     */
    #[Route('', name: 'list')]
    public function listAction(
        Request $request,
        PagerService $pagerService,
        IntrigueRepository $intrigueRepository,
    ): Response {
        $pagerService->setRequest($request)->setRepository($intrigueRepository);

        return $this->render('intrigue/list.twig', [
            'pagerService' => $pagerService,
            'paginator' => $intrigueRepository->searchPaginated($pagerService),
        ]);
    }

    /**
     * Ajouter une intrigue.
     */
    #[Route('/add', name: 'add')]
    public function addAction(Request $request, EntityManagerInterface $entityManager): RedirectResponse|Response
    {
        $intrigue = new Intrigue();
        $form = $this->formulaire($intrigue, 'add', "Ajouter l'intrigue");

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $intrigue = $form->getData();

            if (!$intrigue->getDescription()) {
                $this->addFlash('error', 'la description de votre intrigue est obligatoire.');
            } elseif (!$intrigue->getText()) {
                $this->addFlash('error', 'le texte de votre intrigue est obligatoire.');
            } else {
                $intrigue->setUser($this->getUser());

                $this->rattacherLiens($intrigue);

                $entityManager->persist($intrigue);
                $entityManager->flush();

                // TODO : prévenir les scénaristes des groupes concernés

                $this->addFlash('success', 'Votre intrigue a été ajouté.');

                return $this->redirectToRoute('intrigue.list', [], 303);
            }
        }

        return $this->render('intrigue/add.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{intrigue}', name: 'detail', requirements: ['intrigue' => Requirement::DIGITS])]
    public function detailAction(#[MapEntity] Intrigue $intrigue): Response
    {
        return $this->render('intrigue/detail.twig', [
            'intrigue' => $intrigue,
        ]);
    }

    /**
     * Mettre à jour une intrigue.
     */
    #[Route('/{intrigue}/update', name: 'update', requirements: ['intrigue' => Requirement::DIGITS])]
    public function updateAction(
        Request $request,
        EntityManagerInterface $entityManager,
        Intrigue $intrigue,
    ): RedirectResponse|Response {
        // Liens avant édition, pour supprimer ceux que le formulaire a retirés
        $liensOriginaux = array_map(static fn (Collection $liens): array => $liens->toArray(), $this->liens($intrigue));

        $form = $this->formulaire($intrigue, 'enregistrer', 'Enregistrer');
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $intrigue = $form->getData();
            $intrigue->setDateUpdate(new DateTime('NOW'));
            $this->rattacherLiens($intrigue);

            foreach ($this->liens($intrigue) as $type => $liens) {
                foreach ($liensOriginaux[$type] as $lien) {
                    if ($liens->contains($lien)) {
                        continue;
                    }

                    $entityManager->remove($lien);
                }
            }

            // Trace de la modification
            $modification = new IntrigueHasModification();
            $modification->setUser($this->getUser());
            $modification->setIntrigue($intrigue);
            $entityManager->persist($modification);
            $entityManager->persist($intrigue);
            $entityManager->flush();

            // TODO : prévenir les scénaristes des groupes concernés et les auteurs des modifications précédentes

            $this->addFlash('success', 'Votre intrigue a été modifiée.');

            return $this->redirectToRoute('intrigue.detail', ['intrigue' => $intrigue->getId()], 303);
        }

        return $this->render('intrigue/update.twig', [
            'form' => $form->createView(),
            'intrigue' => $intrigue,
        ]);
    }

    /**
     * Supression d'une intrigue.
     */
    #[Route('/{intrigue}/delete', name: 'delete', requirements: ['intrigue' => Requirement::DIGITS])]
    public function deleteAction(
        Request $request,
        EntityManagerInterface $entityManager,
        Intrigue $intrigue,
    ): RedirectResponse|Response {
        $form = $this->createForm(IntrigueDeleteType::class, $intrigue)->add('supprimer', SubmitType::class, [
            'label' => 'Supprimer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $intrigue = $form->getData();
            $entityManager->remove($intrigue);
            $entityManager->flush();

            $this->addFlash('success', 'L\'intrigue a été supprimée.');

            return $this->redirectToRoute('intrigue.list', [], 303);
        }

        return $this->render('intrigue/delete.twig', [
            'form' => $form->createView(),
            'intrigue' => $intrigue,
        ]);
    }

    /**
     * Ajout d'une relecture.
     */
    #[Route('/{intrigue}/relecture', name: 'relecture.add', requirements: ['intrigue' => Requirement::DIGITS])]
    public function relectureAddAction(
        Request $request,
        EntityManagerInterface $entityManager,
        Intrigue $intrigue,
    ): RedirectResponse|Response {
        $relecture = new Relecture();
        $form = $this->createForm(IntrigueRelectureType::class, $relecture)->add('enregistrer', SubmitType::class, [
            'label' => 'Enregistrer',
            'attr' => [
                'class' => 'btn btn-secondary',
            ],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $relecture = $form->getData();
            $relecture->setUser($this->getUser());
            $relecture->setIntrigue($intrigue);

            $entityManager->persist($relecture);
            $entityManager->flush();

            /*
             * TODO NOTIFY
             * Envoyer une notification à tous les scénaristes des groupes concernés (hors utilisateur courant)
             */
            foreach ($intrigue->getIntrigueHasGroupes() as $intrigueHasGroupe) {
                if (!$this->getUser()?->getGroupeScenariste()->contains($intrigueHasGroupe->getGroupe())) {
                    // NOTIFY $app['notify']->relecture($intrigue, $intrigueHasGroupe->getGroupe());
                }
            }

            $this->addFlash('success', 'Votre relecture a été enregistrée.');

            return $this->redirectToRoute('intrigue.detail', ['intrigue' => $intrigue->getId()], 303);
        }

        return $this->render('intrigue/relecture.twig', [
            'form' => $form->createView(),
            'intrigue' => $intrigue,
        ]);
    }

    /**
     * Formulaire d'intrigue avec l'état et le bouton d'envoi.
     *
     * @return FormInterface<Intrigue>
     */
    private function formulaire(Intrigue $intrigue, string $bouton, string $libelle): FormInterface
    {
        return $this
            ->createForm(IntrigueType::class, $intrigue)
            ->add('state', ChoiceType::class, [
                'required' => true,
                'label' => 'Etat',
                'choices' => [
                    'L\'élément est actif' => 'ACTIF',
                    'L\'élément est inactif' => 'INACTIF',
                ],
            ])
            ->add($bouton, SubmitType::class, [
                'label' => $libelle,
                'attr' => [
                    'class' => 'btn btn-secondary',
                ],
            ]);
    }

    /**
     * Collections de liens d'une intrigue (groupes, groupes secondaires, documents, lieux, événements, objectifs).
     *
     * @return array{
     *     groupes: Collection<int, IntrigueHasGroupe>,
     *     groupesSecondaires: Collection<int, IntrigueHasGroupeSecondaire>,
     *     documents: Collection<int, IntrigueHasDocument>,
     *     lieux: Collection<int, IntrigueHasLieu>,
     *     evenements: Collection<int, IntrigueHasEvenement>,
     *     objectifs: Collection<int, IntrigueHasObjectif>
     * }
     */
    private function liens(Intrigue $intrigue): array
    {
        return [
            'groupes' => $intrigue->getIntrigueHasGroupes(),
            'groupesSecondaires' => $intrigue->getIntrigueHasGroupeSecondaires(),
            'documents' => $intrigue->getIntrigueHasDocuments(),
            'lieux' => $intrigue->getIntrigueHasLieus(),
            'evenements' => $intrigue->getIntrigueHasEvenements(),
            'objectifs' => $intrigue->getIntrigueHasObjectifs(),
        ];
    }

    /**
     * Rattache à l'intrigue les liens ajoutés par le formulaire.
     */
    private function rattacherLiens(Intrigue $intrigue): void
    {
        foreach ($this->liens($intrigue) as $liens) {
            foreach ($liens as $lien) {
                $lien->setIntrigue($intrigue);
            }
        }
    }
}
