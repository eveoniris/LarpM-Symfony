<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Lieu;
use App\Form\LieuDeleteType;
use App\Form\LieuDocumentType;
use App\Form\LieuType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SCENARISTE')]
class LieuController extends AbstractController
{
    /**
     * Liste des lieux.
     */
    #[Route('/lieu', name: 'lieu.index')]
    public function indexAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        $repo = $entityManager->getRepository('\\' . Lieu::class);
        $lieux = $repo->findPaginated($this->getRequestPage(), $this->getRequestLimit(), 'nom');

        return $this->render('lieu/index.twig', ['paginator' => $lieux]);
    }

    /**
     * Imprimer la liste des documents.
     */
    #[Route('/lieu/print', name: 'lieu.print')]
    public function printAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        $lieux = $entityManager->getRepository('\\' . Lieu::class)->findAllOrderedByNom();

        return $this->render('lieu/print.twig', ['lieux' => $lieux]);
    }

    /**
     * Télécharger la liste des lieux.
     */
    #[Route('/lieu/download', name: 'lieu.download')]
    public function downloadAction(EntityManagerInterface $entityManager): StreamedResponse
    {
        /** @var list<Lieu> $lieux */
        $lieux = $entityManager->getRepository(Lieu::class)->findAllOrderedByNom();

        return $this->csvIso('eveoniris_lieux', ['nom', 'description', 'documents'], static function () use ($lieux): iterable {
            foreach ($lieux as $lieu) {
                $documents = '';
                foreach ($lieu->getDocuments() as $document) {
                    $documents .= $document->getIdentity() . ', ';
                }

                yield [$lieu->getNom(), $lieu->getDescriptionRaw(), $documents];
            }
        });
    }

    /**
     * Ajouter un lieu.
     */
    #[Route('/lieu/add', name: 'lieu.add')]
    public function addAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(LieuType::class, new Lieu())->add('save', \Symfony\Component\Form\Extension\Core\Type\SubmitType::class, [
            'label' => 'Sauvegarder',
        ])->add('save_continue', \Symfony\Component\Form\Extension\Core\Type\SubmitType::class, [
            'label' => 'Sauvegarder & continuer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $lieu = $form->getData();

            $entityManager->persist($lieu);
            $entityManager->flush();

            $this->addFlash('success', 'Le lieu a été ajouté.');

            if ($form->get('save') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save')->isClicked()) {
                return $this->redirectToRoute('lieu.index', [], 303);
            } elseif ($form->get('save_continue') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save_continue')->isClicked()) {
                return $this->redirectToRoute('lieu.add', [], 303);
            }
        }

        return $this->render('lieu/add.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Détail d'un lieu.
     */
    #[Route('/lieu/{lieu}', name: 'lieu.detail')]
    public function detailAction(Request $request, EntityManagerInterface $entityManager, Lieu $lieu): Response
    {
        return $this->render('lieu/detail.twig', ['lieu' => $lieu]);
    }

    /**
     * Mise à jour d'un lieu.
     */
    #[Route('/lieu/{lieu}/update', name: 'lieu.update')]
    public function updateAction(Request $request, EntityManagerInterface $entityManager, Lieu $lieu): Response
    {
        $form = $this->createForm(LieuType::class, $lieu)->add('save', \Symfony\Component\Form\Extension\Core\Type\SubmitType::class, ['label' => 'Sauvegarder']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $lieu = $form->getData();
            $entityManager->persist($lieu);
            $entityManager->flush();

            $this->addFlash('success', 'Le lieu a été modifié.');

            return $this->redirectToRoute('lieu.index', [], 303);
        }

        return $this->render('lieu/update.twig', [
            'lieu' => $lieu,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Suppression d'un lieu.
     */
    #[Route('/lieu/{lieu}/delete', name: 'lieu.delete')]
    public function deleteAction(Request $request, EntityManagerInterface $entityManager, Lieu $lieu): Response
    {
        $form = $this->createForm(LieuDeleteType::class, $lieu)->add('save', \Symfony\Component\Form\Extension\Core\Type\SubmitType::class, ['label' => 'Supprimer']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $lieu = $form->getData();

            $entityManager->remove($lieu);
            $entityManager->flush();

            $this->addFlash('success', 'Le lieu a été supprimé.');

            return $this->redirectToRoute('lieu.index', [], 303);
        }

        return $this->render('lieu/delete.twig', [
            'lieu' => $lieu,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Gestion de la liste des documents lié à un lieu.
     */
    #[Route('/lieu/{lieu}/document', name: 'lieu.documents')]
    public function documentAction(Request $request, EntityManagerInterface $entityManager, Lieu $lieu): Response
    {
        $form = $this->createForm(LieuDocumentType::class, $lieu)->add('submit', \Symfony\Component\Form\Extension\Core\Type\SubmitType::class, ['label' => 'Enregistrer']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $lieu = $form->getData();
            $entityManager->persist($lieu);
            $entityManager->flush();

            $this->addFlash('success', 'Le document a été ajouté au lieu.');

            return $this->redirectToRoute('lieu.detail', ['lieu' => $lieu->getId()]);
        }

        return $this->render('lieu/documents.twig', [
            'lieu' => $lieu,
            'form' => $form->createView(),
        ]);
    }
}
