<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Gn;
use App\Repository\GnRepository;
use App\Repository\ParticipantRepository;
use App\Service\PagerService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SCENARISTE')]
class TrombinoscopeController extends AbstractController
{
    /**
     * Le trombinoscope général.
     */
    #[Route('/trombinoscope', name: 'trombinoscope.index')]
    public function indexAction(
        Request $request,
        PagerService $pagerService,
        ParticipantRepository $participantRepository,
        GnRepository $gnRepository,
    ): RedirectResponse|Response {
        $gn = $this->prochainGn($gnRepository);
        if (!$gn instanceof Gn) {
            return $this->redirectToRoute('homepage');
        }

        $pagerService->setRequest($request)->setRepository($participantRepository)->setLimit(50);

        return $this->render('trombinoscope.twig', [
            'gn' => $gn,
            'pagerService' => $pagerService,
            'paginator' => $participantRepository->searchPaginatedByGn($pagerService, (int) $gn->getId()),
        ]);
    }

    /**
     * Permet de selectionner des personnages pour faire un trombinoscope.
     */
    #[Route('/trombinoscope/perso', name: 'trombinoscope.perso')]
    public function persoAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        $personnages = null;
        $titre = null;

        $form = $this
            ->createFormBuilder()
            ->add('titre', TextType::class, [
                'label' => 'Le titre de votre sélection',
            ])
            ->add('ids', TextareaType::class, [
                'label' => 'Indiquez les numéros des personnages séparé d\'un espace',
            ])
            ->add('send', \Symfony\Component\Form\Extension\Core\Type\SubmitType::class, ['label' => 'Envoyer'])
            ->add('print', \Symfony\Component\Form\Extension\Core\Type\SubmitType::class, ['label' => 'Imprimer'])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $titre = $data['titre'];
            $ids = $data['ids'];
            $ids = preg_split('/\D+/', (string) $ids, -1, \PREG_SPLIT_NO_EMPTY);
            $repo = $entityManager->getRepository('\\' . \App\Entity\Personnage::class);
            $personnages = $repo->findByIds($ids);

            if ($form->get('print') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('print')->isClicked()) {
                return $this->render('trombinoscopePersoPrint.twig', [
                    'titre' => $titre,
                    'personnages' => $personnages,
                ]);
            }
        }

        return $this->render('trombinoscopePerso.twig', [
            'titre' => $titre,
            'personnages' => $personnages,
            'form' => $form->createView(),
        ]);
    }
}
