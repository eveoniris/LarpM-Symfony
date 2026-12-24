<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\PersonnagesReligions;
use App\Entity\Religion;
use App\Entity\ReligionLevel;
use App\Enum\Role;
use App\Form\Religion\ReligionBlasonType;
use App\Form\Religion\ReligionDeleteType;
use App\Form\Religion\ReligionLevelType;
use App\Form\Religion\ReligionType;
use App\Repository\ReligionLevelRepository;
use App\Repository\ReligionRepository;
use App\Security\MultiRolesExpression;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Imagine\Gd\Imagine;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;

class ReligionController extends AbstractController
{
    /**
     * Ajoute une religion.
     */
    #[Route('/religion/add', name: 'religion.add')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE))]
    public function addAction(Request $request): Response
    {
        $religion = new Religion();

        $form = $this->createForm(ReligionType::class, $religion)->add('save', SubmitType::class, [
            'label' => 'Sauvegarder',
        ])->add('save_continue', SubmitType::class, ['label' => 'Sauvegarder & continuer']);

        $form->handleRequest($request);

        // si l'utilisateur soumet une nouvelle religion
        if ($form->isSubmitted() && $form->isValid()) {
            $religion = $form->getData();
            $this->entityManager->persist($religion);
            $this->entityManager->flush();

            $this->addFlash('success', 'La religion a été ajoutée.');

            // l'utilisateur est redirigé soit vers la liste des religions, soit vers de nouveau
            // vers le formulaire d'ajout d'une religion
            if ($form->get('save') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save')->isClicked()) {
                return $this->redirectToRoute('religion.list', [], 303);
            }

            if ($form->get('save_continue') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save_continue')->isClicked()) {
                return $this->redirectToRoute('religion.add', [], 303);
            }
        }

        return $this->render('religion/add.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Récupération de l'image du blason d'une religion.
     */
    #[Route('/religion/{religion}/blason', name: 'religion.blason', methods: ['GET'])]
    public function blasonAction(#[MapEntity] Religion $religion): Response
    {
        $blason = basename($religion->getBlason());
        $filename = null;

        if ('' !== $blason) {
            // Dossier courant (religions), repli sur l'ancien dossier d'upload (blasons).
            foreach (['religions', 'blasons'] as $dossier) {
                $candidat = __DIR__ . '/../../assets/img/' . $dossier . '/' . $blason;
                if (is_file($candidat)) {
                    $filename = $candidat;

                    break;
                }
            }
        }

        if (null === $filename) {
            throw $this->createNotFoundException('Blason introuvable.');
        }

        $mime = match (strtolower(pathinfo($filename, \PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'bmp' => 'image/bmp',
            default => 'image/png',
        };

        $response = new Response((string) file_get_contents($filename));
        $response->headers->set('Content-Type', $mime);

        return $response;
    }

    /**
     * Supression d'une religion.
     */
    #[Route('/religion/{religion}/delete', name: 'religion.delete')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE))]
    public function deleteAction(
        Request $request,
        EntityManagerInterface $entityManager,
        Religion $religion,
    ): RedirectResponse|Response {
        $form = $this->createForm(ReligionDeleteType::class, $religion)->add('delete', SubmitType::class, [
            'label' => 'Supprimer',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $religion = $form->getData();

            foreach ($religion->getPersonnages() as $personnage) {
                $personnage->removeReligion($religion);
                $entityManager->persist($personnage);
            }

            foreach ($religion->getTerritoires() as $territoire) {
                if ($territoire->getReligion() == $religion) {
                    $territoire->setReligion(null);
                }
                $territoire->removeReligion($religion);
                $entityManager->persist($territoire);
            }

            $entityManager->remove($religion);
            $entityManager->flush();
            $this->addFlash('success', 'La religion a été supprimée.');

            return $this->redirectToRoute('religion.list', [], 303);
        }

        return $this->render('religion/delete.twig', [
            'religion' => $religion,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Detail d'une religion.
     */
    #[Route('/religion/{religion}/detail', name: 'religion.detail')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE, Role::SCENARISTE))]
    public function detailAction(Religion $religion): Response
    {
        return $this->render('religion/detail.twig', [
            'religion' => $religion,
        ]);
    }

    /**
     * Affiche la liste des religions.
     */
    #[Route('/religion', name: 'religion.list')]
    public function indexAction(Request $request, ReligionRepository $religionRepository): Response
    {
        $page = max(1, $request->query->getInt('page', 1));
        $orderBy = $request->query->getString('order_by', 'label');
        $orderDir = 'DESC' === $request->query->getString('order_dir') ? 'DESC' : 'ASC';
        $search = trim($request->query->getString('search', ''));
        $limit = 10;

        $canSeeSecret = $this->hasRoles([Role::REGLE, Role::SCENARISTE]);

        $qb = $religionRepository
            ->createQueryBuilder('religion')
            ->orderBy('religion.' . $orderBy, $orderDir)
            ->setMaxResults($limit)
            ->setFirstResult(($page - 1) * $limit);

        if (!$canSeeSecret) {
            $qb->andWhere('religion.secret = 0');
        }
        if ($search !== '') {
            $qb->andWhere('religion.label LIKE :search')->setParameter('search', '%' . $search . '%');
        }

        $paginator = new Paginator($qb->getQuery());

        return $this->render('religion\list.twig', [
            'paginator' => $paginator,
            'limit' => $limit,
            'page' => $page,
            'search' => $search,
            'isAdmin' => $this->hasRoles([Role::REGLE, Role::ORGA]),
            'canViewAdmin' => $this->isGranted(Role::SCENARISTE->value),
        ]);
    }

    /**
     * Ajoute un niveau de fanatisme.
     */
    #[Route('/religion/level/add', name: 'religion.level.add')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE))]
    public function levelAddAction(Request $request, EntityManagerInterface $entityManager): RedirectResponse|Response
    {
        $religionLevel = new ReligionLevel();

        $form = $this->createForm(ReligionLevelType::class, $religionLevel)->add('save', SubmitType::class, [
            'label' => 'Sauvegarder',
        ])->add('save_continue', SubmitType::class, ['label' => 'Sauvegarder & continuer']);

        $form->handleRequest($request);

        // si l'utilisateur soumet une nouvelle religion
        if ($form->isSubmitted() && $form->isValid()) {
            $religionLevel = $form->getData();

            $entityManager->persist($religionLevel);
            $entityManager->flush();

            $this->addFlash('success', 'Le niveau de religion a été ajoutée.');

            // l'utilisateur est redirigé soit vers la liste des niveaux de religions, soit vers de nouveau
            // vers le formulaire d'ajout d'un niveau de religion
            if ($form->get('save') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save')->isClicked()) {
                return $this->redirectToRoute('religion.level', [], 303);
            }
            if ($form->get('save_continue') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save_continue')->isClicked()) {
                return $this->redirectToRoute('religion.level.add', [], 303);
            }
        }

        return $this->render('religion/level/add.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Detail d'un niveau de fanatisme.
     */
    #[Route('/religion/level/{religionLevel}/detail', name: 'religion.level.detail')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE, Role::SCENARISTE))]
    public function levelDetailAction(ReligionLevel $religionLevel): Response
    {
        return $this->render('religion/level/detail.twig', ['religionLevel' => $religionLevel]);
    }

    /**
     * affiche la liste des niveaux de fanatisme.
     */
    #[Route('/religion/level', name: 'religion.level')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE, Role::SCENARISTE))]
    public function levelIndexAction(ReligionLevelRepository $religionLevelRepository): Response
    {
        return $this->render('religion/level/index.twig', ['religionLevels' => $religionLevelRepository->findAllOrderedByIndex()]);
    }

    /**
     * Modifie un niveau de religion. Si l'utilisateur clique sur "sauvegarder", le niveau de religion est sauvegardée et
     * l'utilisateur est redirigé vers la liste des niveaux de religions.
     * Si l'utilisateur clique sur "supprimer", le niveau religion est supprimée et l'utilisateur est
     * redirigé vers la liste de niveaux de religions.
     */
    #[Route('/religion/level/{religionLevel}/update', name: 'religion.level.update')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE))]
    public function levelUpdateAction(
        Request $request,
        EntityManagerInterface $entityManager,
        ReligionLevel $religionLevel,
    ): RedirectResponse|Response {
        $form = $this->createForm(ReligionLevelType::class, $religionLevel)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ])->add('delete', SubmitType::class, ['label' => 'Supprimer']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $religionLevel = $form->getData();

            if ($form->get('update') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('update')->isClicked()) {
                $entityManager->persist($religionLevel);
                $entityManager->flush();
                $this->addFlash('success', 'Le niveau de religion a été mise à jour.');

                return $this->redirectToRoute('religion.level.detail', ['religionLevel' => $religionLevel->getId()], 303);
            } elseif ($form->get('delete') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('delete')->isClicked()) {
                $entityManager->remove($religionLevel);
                $entityManager->flush();
                $this->addFlash('success', 'Le niveau de religion a été supprimée.');

                return $this->redirectToRoute('religion.level', [], 303);
            }
        }

        return $this->render('religion/level/update.twig', [
            'religionLevel' => $religionLevel,
            'form' => $form->createView(),
        ]);
    }

    /**
     * affiche la liste des religions.
     */
    #[Route('/religion/mail', name: 'religion.mail')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE, Role::SCENARISTE))]
    public function mailAction(ReligionRepository $religionRepository): Response
    {
        return $this->render('religion/mail.twig', [
            'religions' => $religionRepository->getUserEmailsByReligions(),
        ]);
    }

    /**
     * Liste des perso ayant cette religion.
     */
    #[Route('/religion/{religion}/perso', name: 'religion.perso')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE, Role::SCENARISTE))]
    public function persoAction(Religion $religion): Response
    {
        return $this->render('religion/perso.twig', [
            'religion' => $religion,
        ]);
    }

    #[Route('/religion/{religion}/perso/csv', name: 'religion.perso.csv')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE, Role::SCENARISTE))]
    public function persoActionCsv(#[MapEntity] Religion $religion): Response
    {
        return $this->sendCsv(title: 'eveoniris_religion_personnage_' . (new AsciiSlugger())->slug($religion->getLabel()) . '_' . date('Ymd'), content: static function () use ($religion): void {
            $output = fopen('php://output', 'w');
            \assert(false !== $output);

            fputcsv(
                $output,
                [
                    'niveau',
                    'personnageId',
                    'nom',
                    'surnom',
                    'classe',
                    'vivant',
                    'pnj',
                    'lastGn',
                    'email',
                ],
                ';',
            );

            /** @var PersonnagesReligions $personnagesReligion */
            foreach ($religion->getPersonnagesReligions() as $personnagesReligion) {
                $personnage = $personnagesReligion->getPersonnage();

                fputcsv(
                    $output,
                    [
                        $personnagesReligion->getReligionLevel()?->getLabel(),
                        $personnage?->getId(),
                        $personnage?->getNom(),
                        $personnage?->getSurnom(),
                        $personnage?->getClasseName(),
                        $personnage?->getVivant(),
                        $personnage?->isPnj(),
                        $personnage?->getLastParticipant()?->getGn()?->getLabel(),
                        $personnage?->getUser()?->getEmail(),
                    ],
                    ';',
                );
            }
            fclose($output);
        });
    }

    /**
     * Modifie une religion. Si l'utilisateur clique sur "sauvegarder", la religion est sauvegardée et
     * l'utilisateur est redirigé vers la liste des religions.
     * Si l'utilisateur clique sur "supprimer", la religion est supprimée et l'utilisateur est
     * redirigé vers la liste des religions.
     */
    #[Route('/religion/{religion}/update', name: 'religion.update')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE))]
    public function updateAction(
        EntityManagerInterface $entityManager,
        Request $request,
        Religion $religion,
    ): RedirectResponse|Response {
        $form = $this->createForm(ReligionType::class, $religion)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ])->add('delete', SubmitType::class, ['label' => 'Supprimer']);

        $originalSpheres = new ArrayCollection();
        foreach ($religion->getSpheres() as $sphere) {
            $originalSpheres->add($sphere);
        }

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $religion = $form->getData();

            if ($form->get('update') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('update')->isClicked()) {
                foreach ($religion->getSpheres() as $sphere) {
                    if (false != $sphere->getReligions()->contains($religion)) {
                        continue;
                    }

                    $sphere->addReligion($religion);
                }
                foreach ($originalSpheres as $sphere) {
                    if (false != $religion->getspheres()->contains($sphere)) {
                        continue;
                    }

                    $sphere->removeReligion($religion);
                }
                $entityManager->persist($religion);
                $entityManager->flush();
                $this->addFlash('success', 'La religion a été mise à jour.');

                return $this->redirectToRoute('religion.detail', ['religion' => $religion->getId()], 303);

                // return $this->redirectToRoute('religion.detail', [], 303);
            } elseif ($form->get('delete') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('delete')->isClicked()) {
                /*$entityManager->remove($religion);
                 $entityManager->flush();
                 $this->addFlash('success', 'La religion a été supprimée.');*/
                // return $this->redirectToRoute('religion.list', [], 303);
                return $this->redirectToRoute('religion.delete', ['religion' => $religion->getId()], 303);
            }
        }

        return $this->render('religion/update.twig', [
            'religion' => $religion,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Met à jour le blason d'une religion.
     */
    #[Route('/religion/{religion}/updateBlason', name: 'religion.update.blason')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::REGLE))]
    public function updateBlasonAction(
        Request $request,
        EntityManagerInterface $entityManager,
        Religion $religion,
    ): RedirectResponse|Response {
        $form = $this->createForm(ReligionBlasonType::class, $religion)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $files = $request->files->get($form->getName());

            $path = __DIR__ . '/../../assets/img/religions/';
            $filename = $files['blason']->getClientOriginalName();
            $extension = $files['blason']->guessExtension();

            if (!$extension || !\in_array($extension, ['png', 'jpg', 'jpeg', 'bmp'])) {
                $this->addFlash('error', 'Désolé, votre image ne semble pas valide (vérifiez le format de votre image)');

                return $this->redirectToRoute('religion.detail', ['religion' => $religion->getId()], 303);
            }

            $blasonFilename = hash('md5', $this->getUserOrDeny()->getUsername() . $filename . time()) . '.' . $extension;

            $imagine = new Imagine();
            $image = $imagine->open($files['blason']->getPathname());
            $image->resize($image->getSize()->widen(160));
            $image->save($path . $blasonFilename);

            $religion->setBlason($blasonFilename);
            $entityManager->persist($religion);
            $entityManager->flush();

            $this->addFlash('success', 'Le blason a été enregistré');

            return $this->redirectToRoute('religion.detail', ['religion' => $religion->getId()], 303);
        }

        return $this->render('religion/blason.twig', [
            'religion' => $religion,
            'form' => $form->createView(),
        ]);
    }
}
