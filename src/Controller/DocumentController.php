<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Document;
use App\Entity\Groupe;
use App\Entity\Langue;
use App\Entity\Lieu;
use App\Entity\Personnage;
use App\Form\DocumentType;
use App\Repository\DocumentRepository;
use App\Service\PagerService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SCENARISTE')]
#[Route('/document', name: 'document.')]
class DocumentController extends AbstractController
{
    /**
     * Ajouter un document.
     */
    #[Route('/add', name: 'add')]
    public function addAction(Request $request): RedirectResponse|Response
    {
        return $this->handleCreateOrUpdate($request, new Document(), DocumentType::class);
    }

    /** @param array<int, array<string, string|null>> $breadcrumb @param array<string, string> $routes @param array<string, string> $msg */
    protected function handleCreateOrUpdate(
        Request $request,
        object $entity,
        string $formClass,
        array $breadcrumb = [],
        array $routes = [],
        array $msg = [],
        ?callable $entityCallback = null,
    ): RedirectResponse|Response {
        if (!$entityCallback) {
            // TODO debug why we do not store the docUrl
            $entityCallback = function (Document $document, FormInterface $form): Document {
                $document->setUser($this->getUser());
                $document->handleUpload($this->fileUploader);

                return $document;
            };
        }

        return parent::handleCreateOrUpdate(
            request: $request,
            entity: $entity,
            formClass: $formClass,
            breadcrumb: $breadcrumb,
            routes: $routes,
            msg: [
                'entity' => $this->translator->trans('document'),
                'entity_added' => $this->translator->trans('Le document a été ajouté'),
                'entity_updated' => $this->translator->trans('Le document a été mis à jour'),
                'entity_deleted' => $this->translator->trans('Le document a été supprimé'),
                'entity_list' => $this->translator->trans('Liste des documents'),
                'title_add' => $this->translator->trans('Ajouter un document'),
                'title_update' => $this->translator->trans('Modifier un documents'),
                ...$msg,
            ],
            entityCallback: $entityCallback,
        );
    }

    /**
     * Suppression d'un document.
     */
    #[Route('/{document}/delete', name: 'delete', requirements: ['document' => Requirement::DIGITS])]
    public function deleteAction(#[MapEntity] Document $document): RedirectResponse|Response
    {
        return $this->genericDelete($document, 'Supprimer un document', 'Le document a été supprimé', 'document.list', [
            ['route' => $this->generateUrl('document.list'), 'name' => 'Liste des documents'],
            [
                'route' => $this->generateUrl('document.detail', ['document' => $document->getId()]),
                'document' => $document->getId(),
                'name' => $document->getLabel(),
            ],
            ['name' => 'Supprimer un document'],
        ]);
    }

    /**
     * Détail d'un document.
     */
    #[Route('/{document}', name: 'detail', requirements: ['document' => Requirement::DIGITS])]
    public function detailAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Document $document,
    ): Response {
        return $this->render('document/detail.twig', ['document' => $document]);
    }

    /**
     * Télécharger la liste des documents.
     */
    #[Route('/download', name: 'download')]
    public function downloadAction(DocumentRepository $documentRepository): StreamedResponse
    {
        $documents = $documentRepository->findAllOrderedByCode();
        $entete = [
            'code',
            'titre',
            'impression',
            'description',
            'langues',
            'lieux',
            'groupes',
            'personnages',
            'createur',
            'date de création',
            'date de mise à jour',
        ];

        return $this->csvIso('eveoniris_documents', $entete, static function () use ($documents): iterable {
            foreach ($documents as $document) {
                yield [
                    (string) $document->getCode(),
                    (string) $document->getTitre(),
                    $document->getImpression() ? 'Imprimé' : 'Non imprimé',
                    (string) $document->getDescriptionRaw(),
                    implode(
                        ', ',
                        $document
                            ->getLangues()
                            ->map(static fn (Langue $langue): string => (string) $langue->getLabel())
                            ->toArray(),
                    ),
                    implode(
                        ', ',
                        $document
                            ->getLieus()
                            ->map(static fn (Lieu $lieu): string => (string) $lieu->getNom())
                            ->toArray(),
                    ),
                    implode(
                        ', ',
                        $document
                            ->getGroupes()
                            ->map(static fn (Groupe $groupe): string => (string) $groupe->getNom())
                            ->toArray(),
                    ),
                    implode(
                        ', ',
                        $document
                            ->getPersonnages()
                            ->map(static fn (Personnage $personnage): string => (string) $personnage->getNom())
                            ->toArray(),
                    ),
                    $document->getUser()?->getUsername(),
                    (string) $document->getCreationDate()?->format('Y-m-d H:i:s'),
                    (string) $document->getUpdateDate()?->format('Y-m-d H:i:s'),
                ];
            }
        });
    }

    /**
     * Téléchargement du fichier lié au document.
     */
    #[Route('/get/{document}', name: 'get', requirements: ['document' => Requirement::DIGITS])]
    public function getAction(#[MapEntity] Document $document): BinaryFileResponse
    {
        return $this->sendDocument($document);
    }

    /**
     * Liste des documents.
     */
    #[Route('', name: 'index')]
    #[Route('', name: 'list')]
    public function indexAction(
        Request $request,
        PagerService $pagerService,
        DocumentRepository $documentRepository,
    ): Response {
        // TODO la recherche sur critère précis ne fonctionne pas
        $pagerService->setRequest($request)->setRepository($documentRepository);

        return $this->render('document/list.twig', [
            'isAdmin' => true,
            'pagerService' => $pagerService,
            'paginator' => $documentRepository->searchPaginated($pagerService),
        ]);
    }

    /**
     * Imprimer la liste des documents.
     */
    #[Route('/print', name: 'print')]
    public function printAction(DocumentRepository $documentRepository): Response
    {
        return $this->render('document/print.twig', ['documents' => $documentRepository->findAllOrderedByCode()]);
    }

    /**
     * Mise à jour d'un document.
     */
    #[Route('/{document}/update', name: 'update')]
    public function updateAction(Request $request, #[MapEntity] Document $document): RedirectResponse|Response
    {
        return $this->handleCreateOrUpdate($request, $document, DocumentType::class);
    }
}
