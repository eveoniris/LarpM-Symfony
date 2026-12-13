<?php

declare(strict_types=1);

namespace App\Controller\Personnage;

use App\Controller\AbstractPersonnageController;
use App\Entity\Document;
use App\Entity\Loi;
use App\Entity\Personnage;
use App\Entity\User;
use App\Enum\DocumentType;
use App\Enum\FolderType;
use App\Enum\Role;
use App\Form\Personnage\PersonnageDocumentType;
use App\Form\TrombineType;
use App\Repository\EnveloppeLigneRepository;
use App\Security\MultiRolesExpression;
use App\Service\PersonnageVisibilityService;
use Imagine\Gd\Imagine;
use Imagine\Image\Box;
use RuntimeException;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Documents d'un personnage : trombine, fiche, enveloppe, export et documents liés.
 */
#[Route('/personnage', name: 'personnage.')]
final class PersonnageDocumentController extends AbstractPersonnageController
{
    /**
     * Obtenir une image protégée.
     */
    #[Route('/{personnage}/trombine', name: 'trombine')]
    public function getTrombineAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
        PersonnageVisibilityService $visibility,
    ): Response {
        // Les listes affichent la photo dans des <img> : un refus renvoie l'image par défaut plutôt qu'une redirection.
        if (!$visibility->canViewTrombine($personnage)) {
            return $this->sendNoImageAvailable();
        }

        // PROD path https://larpmanager.eveoniris.com/ => ???
        // PROD lARPV2 https://larpm.eveoniris.com/ => ???
        $miniature = $request->query->get('miniature');
        $projectDir = $this->fileUploader->getProjectDirectory();

        $filename = $personnage->getTrombine($projectDir);
        if (!file_exists($filename)) {
            // get old ?
            $paths = [
                'v2' => $projectDir . FolderType::Private->value . DocumentType::Image->value . '/',
                'v22' => $projectDir . FolderType::Trombine->value . DocumentType::Photos->value . '/',
                'v1' => $projectDir . '/../larpmanager/private/img/',
                'last' => $projectDir . '/../larpm/private/img/',
            ];

            foreach ($paths as $type => $path) {
                $filename = $path . $personnage->getTrombineUrl();
                if (!str_contains($personnage->getTrombineUrl(), '.')) {
                    $filename .= '.jpg';
                }

                if (file_exists($filename)) {
                    break;
                }

                if ('last' === $type) {
                    return $this->sendNoImageAvailable($filename);
                }
            }
        }

        if ($miniature) {
            try {
                $image = (new Imagine())->open($filename);
            } catch (RuntimeException $e) {
                return $this->sendNoImageAvailable($filename);
            }

            $response = new StreamedResponse();
            $response->headers->set('Cache-Control', 'private, max-age=86400');
            $response->headers->set('Content-Type', 'image/jpeg');
            $response->setCallback(static function () use ($image): void {
                echo $image->thumbnail(new Box(200, 200))->get('jpeg');
                flush();
            });
        } else {
            $response = new BinaryFileResponse($filename);
            $response->setAutoLastModified();
            $response->headers->set('Cache-Control', 'private, max-age=86400');

            $ext = strtolower($personnage->getTrombineUrl());
            if (str_ends_with($ext, '.png')) {
                $response->headers->set('Content-Type', 'image/png');
            }
            if (str_ends_with($ext, '.gif')) {
                $response->headers->set('Content-Type', 'image/gif');
            }
            $request->query->get('debug') && $response->headers->set('X-debug-FILE', $filename);
        }

        return $response;
    }

    /**
     * Mise à jour de la photo.
     */
    #[Route('/{personnage}/trombine/update', name: 'trombine.update')]
    #[IsGranted('ROLE_USER')]
    public function updateTrombineAction(
        Request $request,
        Personnage $personnage,
    ): RedirectResponse|Response {
        /** @var User $user */
        $user = $this->getUser();

        if (!$this->hasRoles([Role::ADMIN, Role::SCENARISTE]) && $user->getId() !== $personnage->getUser()?->getId()) {
            $this->addFlash('error', "Vous n'avez pas les permissions requises pour modifier une trombine");
            $this->redirect($request->headers->get('referer'));
            $this->redirectToRoute('homepage', [], 303);
        }

        $form = $this->createForm(TrombineType::class, $personnage)->add('envoyer', SubmitType::class, [
            'label' => 'Envoyer',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Personnage $personnage */
            $personnage = $form->getData();
            $personnage->handleUpload($this->fileUploader);

            // todo can be too long            dd($personnage->getTrombineUrl());
            $this->entityManager->persist($personnage);
            $this->entityManager->flush();

            $this->addFlash('success', 'Votre photo a été enregistrée');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('personnage/trombine.twig', [
            'personnage' => $personnage,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Gestion des documents liés à un personnage.
     */
    #[Route('/{personnage}/documents', name: 'documents')]
    #[IsGranted(Role::SCENARISTE->value)]
    public function documentAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse|Response {
        $participant = $this->getParticipant($personnage, $request);
        if ($r = $this->checkPersonnageGroupeLock($personnage, $participant)) {
            return $r;
        }

        $form = $this->createForm(PersonnageDocumentType::class, $personnage)->add('submit', SubmitType::class, [
            'label' => 'Enregistrer',
            'attr' => ['class' => 'btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $personnage = $form->getData();
            $this->entityManager->persist($personnage);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le document a été ajouté au personnage.');

            return $this->redirectToRoute('personnage.detail.tab', ['personnage' => $personnage->getId(), 'tab' => 'enveloppe'], 303);
        }

        return $this->render('personnage/documents.twig', [
            'personnage' => $personnage,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{personnage}/enveloppe/print', name: 'enveloppe.print')]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role::ORGA))]
    public function enveloppePrintAction(
        #[MapEntity]
        Personnage $personnage,
        EnveloppeLigneRepository $enveloppeLigneRepository,
    ): Response {
        return $this->render('personnage/enveloppe.twig', [
            'personnage' => $personnage,
            'langueMateriel' => $personnage->getLangueMateriel(),
            'enveloppeLignes' => $enveloppeLigneRepository->findParPersonnage($personnage),
        ]);
    }

    /**
     * Exporte la fiche d'un personnage.
     */
    #[Route('/{personnage}/export', name: 'export')]
    public function exportAction(#[MapEntity] Personnage $personnage): Response
    {
        $this->hasAccess($personnage, [Role::SCENARISTE, Role::ORGA, Role::ADMIN]);

        $participant = $personnage->getParticipants()->last();
        $groupe = null;

        if ($participant && $participant->getGroupeGn()) {
            $groupe = $participant->getGroupeGn()->getGroupe();
        }

        return $this->render('personnage/print.twig', [
            'personnage' => $personnage,
            'participant' => $participant,
            'langueMateriel' => $personnage->getLangueMateriel(),
            'groupe' => $groupe,
        ]);
    }

    /**
     * Detail d'un document.
     */
    #[Route('/{personnage}/document/{document}/detail', name: 'document.detail')]
    public function documentDetailAction(
        #[MapEntity]
        Personnage $personnage,
        #[MapEntity]
        Document $document,
    ): RedirectResponse|Response {
        $this->hasAccess($personnage);

        if (!$personnage->isKnownDocument($document)) {
            $this->addFlash('error', 'Vous ne connaissez pas ce document !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->render('document/detail.twig', [
            'document' => $document,
            'personnage' => $personnage,
            'filename' => $document->getPrintLabel(),
        ]);
    }

    #[Route('/{personnage}/loi/{loi}/document', name: 'loi.document')]
    public function loiDocumentAction(Personnage $personnage, Loi $loi): BinaryFileResponse|RedirectResponse
    {
        $this->hasAccess($personnage);

        if (!$this->personnageService->isKnownLoi($personnage, $loi)) {
            $this->addFlash('error', 'Vous ne connaissez pas cette loi !');

            return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
        }

        return $this->sendDocument($loi);
    }
}
