<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Gn;
use App\Entity\Groupe;
use App\Entity\GroupeGn;
use App\Entity\Loi;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Form\FicheRetourGroupe\FicheRetourGroupeImportType;
use App\Form\Gn\GnDeleteType;
use App\Form\Gn\GnType;
use App\Repository\ClasseRepository;
use App\Repository\GnRepository;
use App\Repository\GroupeGnRepository;
use App\Repository\LangueRepository;
use App\Repository\ParticipantRepository;
use App\Repository\PersonnageRepository;
use App\Repository\PersonnageSecondaireRepository;
use App\Repository\QuestionRepository;
use App\Repository\UserRepository;
use App\Security\MultiRolesExpression;
use App\Service\CarteAlchimisteService;
use App\Service\FicheRetourGroupeImportService;
use App\Service\GnLockService;
use App\Service\GroupeService;
use App\Service\PagerService;
use App\Service\PersonnageService;
use App\Service\PrintService;
use ArrayIterator;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[Route('/gn', name: 'gn.')]
class GnController extends AbstractController
{
    /**
     * affiche le formulaire d'ajout d'un gn
     * Lorsqu'un GN est créé, son forum associé doit lui aussi être créé.
     */
    #[Route('/add', name: 'add')]
    #[IsGranted('ROLE_ORGA')]
    public function addAction(Request $request, EntityManagerInterface $entityManager): RedirectResponse|Response
    {
        $form = $this->createForm(GnType::class, new Gn())->add('save', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $gn = $form->getData();
            $entityManager->persist($gn);
            $entityManager->flush();
            $this->addFlash('success', 'Le gn a été ajouté.');

            return $this->redirectToRoute('gn.list', [], 303);
        }

        return $this->render('gn/add.twig', [
            'form' => $form->createView(),
        ]);
    }

    // TODO

    /**
     * Impression des backgrounds des chefs de groupe.
     */
    #[Route('/{gn}/backgrounds/chefs', name: 'groupes.backgrounds.chefs')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function backgroundsChefAction(#[MapEntity] Gn $gn): Response
    {
        $groupes = $gn->getGroupes();
        /** @var ArrayIterator<int, mixed> $iterator */
        $iterator = $groupes->getIterator();
        $iterator->uasort(static fn (Groupe $a, Groupe $b): int => $a->getNumero() <=> $b->getNumero());
        $groupes = new ArrayCollection(iterator_to_array($iterator));

        return $this->render('gn/backgroundsChef.twig', [
            'gn' => $gn,
            'groupes' => $groupes,
        ]);
    }

    /**
     * Impression des backgrounds des groupes.
     */
    #[Route('/{gn}/backgrounds/groupes', name: 'groupes.backgrounds.groupes')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function backgroundsGroupeAction(#[MapEntity] Gn $gn): Response
    {
        $groupes = $gn->getGroupes();
        /** @var ArrayIterator<int, mixed> $iterator */
        $iterator = $groupes->getIterator();
        $iterator->uasort(static fn (Groupe $a, Groupe $b): int => $a->getNumero() <=> $b->getNumero());
        $groupes = new ArrayCollection(iterator_to_array($iterator));

        return $this->render('gn/backgroundsGroupe.twig', [
            'gn' => $gn,
            'groupes' => $groupes,
        ]);
    }

    /**
     * Impression des backgrounds des chefs de groupe.
     */
    #[Route('/{gn}/backgrounds/membres', name: 'groupes.backgrounds.membres')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function backgroundsMembresAction(#[MapEntity] Gn $gn): Response
    {
        $groupes = $gn->getGroupes();
        /** @var ArrayIterator<int, mixed> $iterator */
        $iterator = $groupes->getIterator();
        $iterator->uasort(static fn (Groupe $a, Groupe $b): int => $a->getNumero() <=> $b->getNumero());
        $groupes = new ArrayCollection(iterator_to_array($iterator));

        return $this->render('gn/backgroundsMembres.twig', [
            'gn' => $gn,
            'groupes' => $groupes,
        ]);
    }

    /**
     * Gestion des billets d'un GN.
     */
    #[Route('/{gn}/personnages', name: 'billet')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function billetAction(Request $request, EntityManagerInterface $entityManager, Gn $gn): Response
    {
        $participant = null;

        return $this->render('gn/billet.twig', [
            'gn' => $gn,
            'participant' => $participant,
        ]);
    }

    /**
     * Affiche la billetterie d'un GN.
     */
    #[Route('/{gn}/billetterie', name: 'billetterie')]
    #[IsGranted('ROLE_USER', message: 'You are not allowed to access tho this page.')]
    public function billetterieAction(
        #[MapEntity]
        Gn $gn,
        #[Autowire('%helloasso.plus.enabled%')]
        bool $helloassoEnabled = false,
    ): Response {
        $groupeGns = $gn->getGroupeGnsPj();
        /** @var ArrayIterator<int, mixed> $iterator */
        $iterator = $groupeGns->getIterator();
        $iterator->uasort(static fn (GroupeGn $a, GroupeGn $b): int => $a->getGroupe()->getNumero() <=> $b->getGroupe()->getNumero());

        $groupeGns = new ArrayCollection(iterator_to_array($iterator));

        return $this->render('gn/billetterie.twig', [
            'gn' => $gn,
            'groupeGns' => $groupeGns,
            'helloassoEnabled' => $helloassoEnabled,
        ]);
    }

    #[Route('/{gn}/delete', name: 'delete')]
    #[IsGranted('ROLE_ORGA')]
    public function deleteAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Gn $gn,
    ): RedirectResponse|Response {
        $form = $this->createForm(GnDeleteType::class, $gn)->add('delete', SubmitType::class, [
            'label' => 'Supprimer',
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $gn = $form->getData();
            $entityManager->remove($gn);
            $entityManager->flush();
            $this->addFlash('success', 'Le gn a été supprimé.');

            return $this->redirectToRoute('gn.list');
        }

        return $this->render('gn/delete.twig', [
            'gn' => $gn,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{gn}', name: 'detail')]
    #[IsGranted('ROLE_USER')]
    public function detailAction(
        Request $request,
        #[MapEntity]
        Gn $gn,
        QuestionRepository $questionRepository,
        ParticipantRepository $participantRepository,
        UserRepository $userRepository,
    ): Response {
        $participant = $this->getUser()?->getParticipant($gn);

        if (null !== $participant && $participant->getBesoinValidationCi()) {
            // L'utilisateur n'a pas validé les CG.
            /*return $this->redirectToRoute('User.gn.validationci', [
             'gn' => $gn->getId(),
             ], 303);*/
            return $this->redirectToRoute('user.gn.validationci', ['gn' => $gn->getId()], 303);
        }

        $questions = $questionRepository->findByParticipant($participant);

        // Comptages calculés en SQL (COUNT) pour éviter d'hydrater tous les participants
        // et leurs personnages - uniquement pour les admins qui voient ces statistiques.
        $counts = null;
        if ($this->isGranted('ROLE_ADMIN')) {
            $counts = [
                'total' => $participantRepository->countByGn($gn),
                'billet' => $participantRepository->countWithBilletByGn($gn),
                'pnj' => $participantRepository->countPnjByGn($gn),
                'withoutBillet' => $participantRepository->countWithoutBilletByGn($gn),
                'withoutGroup' => $participantRepository->countWithoutGroupByGn($gn),
                'withoutPerso' => $participantRepository->countWithoutPersoByGn($gn),
            ];
        }

        $usersSansEtatCivil = [];
        if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_GESTION')) {
            $usersSansEtatCivil = $userRepository->findParticipantsForGnButIncompleteEtatCivil($gn);
        }

        return $this->render('gn/detail.twig', [
            'gn' => $gn,
            'participant' => $participant,
            'questions' => $questions,
            'counts' => $counts,
            'usersSansEtatCivil' => $usersSansEtatCivil,
        ]);
    }

    /**
     * Génére le fichier à envoyer à la FédéGN.
     */
    #[Route('/{gn}/fedegn', name: 'fedegn')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function fedegnAction(Request $request, EntityManagerInterface $entityManager, #[MapEntity] Gn $gn): void
    {
        $participants = $gn->getParticipantsFedeGn();
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename=eveoniris_fedegn_' . date('Ymd') . '.csv');
        header('Pragma: no-cache');
        header('Expires: 0');
        $output = fopen('php://output', 'w');
        assert($output !== false);
        // header
        fputcsv(
            $output,
            [
                'Nom',
                'Prénom',
                'Email',
                'Date de naissance',
                'fedegn',
            ],
            ';',
        );
        foreach ($participants as $participant) {
            $line = [];
            $line[] = mb_convert_encoding((string) $participant->getUser()->getEtatCivil()->getNom(), 'ISO-8859-1');
            $line[] = mb_convert_encoding((string) $participant->getUser()->getEtatCivil()->getPrenom(), 'ISO-8859-1');
            $line[] = mb_convert_encoding((string) $participant->getUser()->getEmail(), 'ISO-8859-1');
            if ($participant->getUser()->getEtatCivil()->getDateNaissance()) {
                $line[] = mb_convert_encoding((string) $participant->getUser()->getEtatCivil()->getDateNaissance()->format('Y-m-d'), 'ISO-8859-1');
            } else {
                $line[] = '?';
            }

            if ($participant->getUser()->getEtatCivil()->getFedeGn()) {
                $line[] = mb_convert_encoding((string) $participant->getUser()->getEtatCivil()->getFedeGn(), 'ISO-8859-1');
            } else {
                $line[] = '?';
            }

            fputcsv($output, $line, ';');
        }

        fclose($output);
        exit;
    }

    #[Route('/{gn}/participants/withoutEtatCivil', name: 'participants.withoutEtatCivil')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function participantsWithoEtatCivil(
        Request $request,
        PagerService $pagerService,
        ParticipantRepository $participantRepository,
        #[MapEntity]
        Gn $gn,
    ): Response {
        $pagerService->setRequest($request)->setRepository($participantRepository);
        $alias = $participantRepository->getAlias();
        $queryBuilder = $participantRepository->createQueryBuilder($alias);
        $queryBuilder = $participantRepository->gn($queryBuilder, $gn);
        $queryBuilder = $participantRepository->withoutEtatCivil($queryBuilder);

        // Sort is applied manually: u (user) and ec (etatCivil) aliases come from withoutEtatCivil join
        $allowedSorts = ['ec.nom', 'u.email'];
        $orderByParam = $request->query->getString('order_by');
        $applied = false;
        foreach (array_filter(explode(',', $orderByParam)) as $part) {
            $desc = str_starts_with($part, '-');
            $field = ltrim($part, '-');
            if (in_array($field, $allowedSorts, true)) {
                $queryBuilder->addOrderBy($field, $desc ? 'DESC' : 'ASC');
                $applied = true;
            }
        }
        if (!$applied) {
            $queryBuilder->addOrderBy('ec.nom', 'ASC');
        }

        return $this->render('gn/participantswithoutetatcivil.twig', [
            'gn' => $gn,
            'pagerService' => $pagerService,
            'paginator' => $participantRepository->searchPaginated($pagerService, $queryBuilder),
        ]);
    }

    /**
     * Export CSV de tous les participants du jeu sans état civil complet (sans pagination).
     */
    #[Route('/{gn}/participants/withoutEtatCivil.csv', name: 'participants.withoutEtatCivil.csv')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function participantsWithoutEtatCivilCsv(
        ParticipantRepository $participantRepository,
        #[MapEntity]
        Gn $gn,
    ): StreamedResponse {
        $alias = $participantRepository->getAlias();
        $queryBuilder = $participantRepository->createQueryBuilder($alias);
        $queryBuilder = $participantRepository->gn($queryBuilder, $gn);
        $queryBuilder = $participantRepository->withoutEtatCivil($queryBuilder);
        $queryBuilder->addOrderBy('ec.nom', 'ASC')->addOrderBy('u.email', 'ASC');

        $rows = [];
        /** @var Participant $participant */
        foreach ($queryBuilder->getQuery()->getResult() as $participant) {
            $user = $participant->getUser();
            $etatCivil = $user?->getEtatCivil();
            $rows[] = [
                $participant->getId(),
                $user?->getId(),
                (string) $etatCivil?->getNom(),
                (string) $etatCivil?->getPrenom(),
                (string) $user?->getEmail(),
                (string) $participant->getBillet()?->getLabel(),
            ];
        }

        return $this->sendCsv(
            title: 'eveoniris_participants_sans_etat_civil_' . $gn->getLabel() . '_' . date('Ymd'),
            header: ['Participant ID', 'User ID', 'Nom', 'Prénom', 'Email', 'Billet'],
            dataProvider: $rows,
        );
    }

    /**
     * Liste des groupes prévus sur le jeu.
     */
    #[Route('/{gn}/groupes', name: 'groupes')]
    #[IsGranted('ROLE_USER', message: 'You are not allowed to access tho this page.')]
    public function groupesAction(#[MapEntity] Gn $gn): Response
    {
        $groupes = $gn->getGroupes();
        /** @var ArrayIterator<int, mixed> $iterator */
        $iterator = $groupes->getIterator();
        $iterator->uasort(static fn (Groupe $a, Groupe $b): int => $a->getNumero() <=> $b->getNumero());

        $groupes = new ArrayCollection(iterator_to_array($iterator));

        return $this->render('gn/groupes.twig', [
            'groupes' => $groupes,
            'gn' => $gn,
        ]);
    }

    /**
     * Liste des groupes recherchant des joueurs.
     */
    #[Route('/{gn}/groupes/avecPlace', name: 'groupesPlaces')]
    #[IsGranted('ROLE_USER', message: 'You are not allowed to access tho this page.')]
    public function groupesPlacesAction(#[MapEntity] Gn $gn): Response
    {
        /** @var ArrayCollection<int, Groupe> $groupesPlaces */
        $groupesPlaces = new ArrayCollection();
        /** @var Groupe[] $groupes */
        $groupes = $gn->getGroupes();
        foreach ($groupes as $groupe) {
            $session = $groupe->getSession($gn);

            if ($session?->getPlaceAvailable() > 0 && $groupe->getPj()) {
                $groupesPlaces->add($groupe);
            }
        }

        /** @var ArrayIterator<int, mixed> $iterator */
        $iterator = $groupesPlaces->getIterator();
        $iterator->uasort(static fn (Groupe $a, Groupe $b): int => $a->getNumero() <=> $b->getNumero());
        $groupesPlaces = new ArrayCollection(iterator_to_array($iterator));

        return $this->render('gn/groupes.twig', [
            'groupes' => $groupesPlaces,
            'gn' => $gn,
        ]);
    }

    /**
     * Liste des groupes réservés.
     */
    #[Route('/{gn}/groupes/reserves', name: 'groupesReserves')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function groupesReservesAction(#[MapEntity] Gn $gn): Response
    {
        $groupes = $gn->getGroupesReserves();
        /** @var ArrayIterator<int, mixed> $iterator */
        $iterator = $groupes->getIterator();
        $iterator->uasort(static fn (Groupe $a, Groupe $b): int => $a->getNumero() <=> $b->getNumero());
        $groupes = new ArrayCollection(iterator_to_array($iterator));

        return $this->render('gn/groupesReserves.twig', [
            'groupes' => $groupes,
            'gn' => $gn,
        ]);
    }

    #[Route('', name: 'list')]
    #[IsGranted('ROLE_USER', message: 'You are not allowed to access tho this page.')]
    public function listAction(Request $request, GnRepository $gnRepository, ParticipantRepository $participantRepository): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = 10;

        $paginator = $gnRepository->findPaginated($page, $limit);

        $isAdmin = $this->isGranted('ROLE_ORGA') || $this->isGranted('ROLE_ADMIN');

        // Comptage des billets vendus en une seule requête SQL groupée pour les GN de la page,
        // plutôt que d'hydrater tous les participants de chaque GN.
        $billetCounts = [];
        if ($isAdmin) {
            $gnIds = [];
            foreach ($paginator as $gn) {
                $gnIds[] = $gn->getId();
            }
            $billetCounts = $participantRepository->countWithBilletByGnIds($gnIds);
        }

        return $this->render('gn/list.twig', [
            'paginator' => $paginator,
            'limit' => $limit,
            'page' => $page,
            'isAdmin' => $isAdmin,
            'billetCounts' => $billetCounts,
        ]);
    }

    #[Route('/{gn}/lock', name: 'lock')]
    #[IsGranted('ROLE_ORGA')]
    public function lockAction(
        Request $request,
        GnRepository $gnRepository,
        ClasseRepository $classeRepository,
        PersonnageRepository $personnageRepository,
        PersonnageSecondaireRepository $personnageSecondaireRepository,
        ParticipantRepository $participantRepository,
        LangueRepository $langueRepository,
        GnLockService $gnLockService,
        #[MapEntity]
        Gn $gn,
    ): RedirectResponse|Response {
        $form = $this
            ->createFormBuilder()
            ->add('save', SubmitType::class, [
                'label' => "Verrouiller l'édition des groupes du GN",
                'attr' => ['class' => 'btn btn-secondary'],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $gnLockService->verrouiller($gn);

            $this->addFlash('success', 'Le gn a été verrouillé.');

            return $this->redirectToRoute('gn.list', [], 303);
        }

        return $this->render('gn/form.twig', [
            'form' => $form->createView(),
            'gn' => $gn,
        ]);
    }

    /**
     * Liste des participants à un jeu.
     */
    #[IsGranted('ROLE_ORGA')]
    #[Route('/{gn}/participants', name: 'participants')]
    public function participantsAction(
        Request $request,
        PagerService $pagerService,
        ParticipantRepository $participantRepository,
        #[MapEntity]
        Gn $gn,
    ): Response {
        $pagerService->setRequest($request)->setRepository($participantRepository);

        $alias = $participantRepository->getAlias();
        $queryBuilder = $participantRepository->createQueryBuilder($alias);
        $queryBuilder = $participantRepository->gn($queryBuilder, $gn);

        return $this->render('gn/participants.twig', [
            'pagerService' => $pagerService,
            'paginator' => $participantRepository->searchPaginated($pagerService, $queryBuilder),
            'gn' => $gn,
        ]);
    }

    /**
     * Liste des participants à un jeu (CSV).
     */
    #[Route('/{gn}/participantsCSV', name: 'participants.csv')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function participantsCSVAction(
        #[MapEntity]
        Gn $gn,
        ParticipantRepository $participantRepository,
    ): ?StreamedResponse {
        return $this->sendCsv(
            'eveoniris_participants_' . $gn->getLabel() . '_' . date('Ymd'),
            header: [
                'ID participant',
                'Participant',
                'Email',
                'Discord',
                'Billet',
                'Restauration',
                'ID personnage',
                'Personnage',
                'N° groupe',
                'Groupe',
            ],
            dataProvider: $participantRepository->getParticipantsGn($gn),
        );
    }

    #[Route('/{gn}/emails/all.csv', name: 'emails.all')]
    #[IsGranted('ROLE_ORGA')]
    public function emailsAllAction(#[MapEntity] Gn $gn, ParticipantRepository $participantRepository): StreamedResponse
    {
        return $this->sendCsv(title: 'emails_tous_inscrits_gn_' . $gn->getId() . '_' . date('Ymd'), query: $participantRepository->getEmailsAll($gn), header: ['Prénom', 'Nom', 'Email', 'Groupe']);
    }

    #[Route('/{gn}/emails/valides.csv', name: 'emails.valides')]
    #[IsGranted('ROLE_ORGA')]
    public function emailsValidesAction(#[MapEntity] Gn $gn, ParticipantRepository $participantRepository): StreamedResponse
    {
        return $this->sendCsv(title: 'emails_inscrits_valides_gn_' . $gn->getId() . '_' . date('Ymd'), query: $participantRepository->getEmailsValides($gn), header: [
            'Prénom',
            'Nom',
            'Email',
            'Groupe',
        ]);
    }

    #[Route('/{gn}/emails/responsables.csv', name: 'emails.responsables')]
    #[IsGranted('ROLE_ORGA')]
    public function emailsResponsablesAction(#[MapEntity] Gn $gn, GroupeGnRepository $groupeGnRepository): StreamedResponse
    {
        return $this->sendCsv(title: 'emails_responsables_gn_' . $gn->getId() . '_' . date('Ymd'), query: $groupeGnRepository->getEmailsResponsables($gn), header: [
            'Prénom',
            'Nom',
            'Email',
            'Groupe',
        ]);
    }

    #[Route('/{gn}/emails/suzerains.csv', name: 'emails.suzerains')]
    #[IsGranted('ROLE_ORGA')]
    public function emailsSuzerainsAction(#[MapEntity] Gn $gn, GroupeGnRepository $groupeGnRepository): StreamedResponse
    {
        return $this->sendCsv(title: 'emails_suzerains_gn_' . $gn->getId() . '_' . date('Ymd'), query: $groupeGnRepository->getEmailsSuzerains($gn), header: ['Prénom', 'Nom', 'Email', 'Groupe']);
    }

    #[Route('/{gn}/emails/connetables.csv', name: 'emails.connetables')]
    #[IsGranted('ROLE_ORGA')]
    public function emailsConnetablesAction(#[MapEntity] Gn $gn, GroupeGnRepository $groupeGnRepository): StreamedResponse
    {
        return $this->sendCsv(title: 'emails_strategies_gn_' . $gn->getId() . '_' . date('Ymd'), query: $groupeGnRepository->getEmailsByRole($gn, 'connetable_id'), header: [
            'Prénom',
            'Nom',
            'Email',
            'Groupe',
        ]);
    }

    #[Route('/{gn}/emails/camarilla.csv', name: 'emails.camarilla')]
    #[IsGranted('ROLE_ORGA')]
    public function emailsCamarillaAction(#[MapEntity] Gn $gn, GroupeGnRepository $groupeGnRepository): StreamedResponse
    {
        return $this->sendCsv(title: 'emails_eminences_grises_gn_' . $gn->getId() . '_' . date('Ymd'), query: $groupeGnRepository->getEmailsByRole($gn, 'camarilla_id'), header: [
            'Prénom',
            'Nom',
            'Email',
            'Groupe',
        ]);
    }

    #[Route('/{gn}/emails/navigateurs.csv', name: 'emails.navigateurs')]
    #[IsGranted('ROLE_ORGA')]
    public function emailsNavigateursAction(#[MapEntity] Gn $gn, GroupeGnRepository $groupeGnRepository): StreamedResponse
    {
        return $this->sendCsv(title: 'emails_navigateurs_gn_' . $gn->getId() . '_' . date('Ymd'), query: $groupeGnRepository->getEmailsByRole($gn, 'navigateur_id'), header: [
            'Prénom',
            'Nom',
            'Email',
            'Groupe',
        ]);
    }

    #[Route('/{gn}/emails/intendants.csv', name: 'emails.intendants')]
    #[IsGranted('ROLE_ORGA')]
    public function emailsIntendantsAction(#[MapEntity] Gn $gn, GroupeGnRepository $groupeGnRepository): StreamedResponse
    {
        return $this->sendCsv(title: 'emails_intendants_gn_' . $gn->getId() . '_' . date('Ymd'), query: $groupeGnRepository->getEmailsByRole($gn, 'intendant_id'), header: [
            'Prénom',
            'Nom',
            'Email',
            'Groupe',
        ]);
    }

    #[Route('/{gn}/emails/diplomates.csv', name: 'emails.diplomates')]
    #[IsGranted('ROLE_ORGA')]
    public function emailsDiplomatesAction(#[MapEntity] Gn $gn, GroupeGnRepository $groupeGnRepository): StreamedResponse
    {
        return $this->sendCsv(title: 'emails_diplomates_gn_' . $gn->getId() . '_' . date('Ymd'), query: $groupeGnRepository->getEmailsByRole($gn, 'diplomate_id'), header: [
            'Prénom',
            'Nom',
            'Email',
            'Groupe',
        ]);
    }

    #[Route('/{gn}/emails/scenaristes.csv', name: 'emails.scenaristes')]
    #[IsGranted('ROLE_ORGA')]
    public function emailsScenaristesAction(#[MapEntity] Gn $gn, UserRepository $userRepository): StreamedResponse
    {
        return $this->sendCsv(title: 'emails_scenaristes_gn_' . $gn->getId() . '_' . date('Ymd'), query: $userRepository->getEmailsByUserRole($gn, 'ROLE_SCENARISTE'), header: [
            'Prénom',
            'Nom',
            'Email',
            'Groupe',
        ]);
    }

    /**
     * Liste des participants à un jeu n'ayant pas encore de billets.
     */
    #[Route('/{gn}/participants/withoutbillet', name: 'participants.withoutbillet')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function participantsWithoutBilletAction(#[MapEntity] Gn $gn): Response
    {
        $participants = $gn->getParticipantsWithoutBillet();

        return $this->render('gn/participantswithoutbillet.twig', [
            'gn' => $gn,
            'participants' => $participants,
        ]);
    }

    /**
     * Liste des participants à un jeu n'ayant pas encore de billets au format CSV.
     */
    #[Route('/{gn}/participants/withoutbillet/csv', name: 'participants.withoutbillet.csv')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function participantsWithoutBilletCSVAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Gn $gn,
    ): void {
        $participants = $gn->getParticipantsWithoutBillet();
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename=eveoniris_participants_sans_billet_' . date('Ymd') . '.csv');
        header('Pragma: no-cache');
        header('Expires: 0');
        $output = fopen('php://output', 'w');
        assert($output !== false);
        // header
        fputcsv(
            $output,
            [
                'Nom',
                'Prénom',
                'Email',
            ],
            ';',
        );
        foreach ($participants as $participant) {
            $line = [];
            $line[] = $participant->getUser() && $participant->getUser()->getEtatCivil()
                ? mb_convert_encoding((string) $participant->getUser()->getEtatCivil()->getNom(), 'ISO-8859-1')
                : '';
            $line[] = $participant->getUser() && $participant->getUser()->getEtatCivil()
                ? mb_convert_encoding((string) $participant->getUser()->getEtatCivil()->getPrenom(), 'ISO-8859-1')
                : '';
            $line[] = $participant->getUser()
                ? mb_convert_encoding((string) $participant->getUser()->getEmail(), 'ISO-8859-1')
                : '';

            fputcsv($output, $line, ';');
        }

        fclose($output);
        exit;
    }

    /**
     * Liste des participants à un jeu ayant un billet mais pas encore de groupe.
     */
    #[Route('/{gn}/participants/withoutgroup', name: 'participants.withoutgroup')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function participantsWithoutGroupAction(#[MapEntity] Gn $gn): Response
    {
        $participants = $gn->getParticipantsWithoutGroup();

        return $this->render('gn/participantswithoutgroup.twig', [
            'gn' => $gn,
            'participants' => $participants,
        ]);
    }

    /**
     * Liste des participants à un jeu ayant un billet mais pas encore de groupe au format CSV.
     */
    #[Route('/{gn}/participants/withoutgroup/csv', name: 'participants.withoutgroup.csv')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function participantsWithoutGroupCSVAction(#[MapEntity] Gn $gn): void
    {
        $participants = $gn->getParticipantsWithoutGroup();
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename=eveoniris_participants_sans_groupe_' . date('Ymd') . '.csv');
        header('Pragma: no-cache');
        header('Expires: 0');
        $output = fopen('php://output', 'w');
        assert($output !== false);
        // header
        fputcsv(
            $output,
            [
                'Nom',
                'Prénom',
                'Email',
            ],
            ';',
        );
        foreach ($participants as $participant) {
            $line = [];
            $line[] = $participant->getUser() && $participant->getUser()->getEtatCivil()
                ? mb_convert_encoding((string) $participant->getUser()->getEtatCivil()->getNom(), 'ISO-8859-1')
                : '';
            $line[] = $participant->getUser() && $participant->getUser()->getEtatCivil()
                ? mb_convert_encoding((string) $participant->getUser()->getEtatCivil()->getPrenom(), 'ISO-8859-1')
                : '';
            $line[] = $participant->getUser()
                ? mb_convert_encoding((string) $participant->getUser()->getEmail(), 'ISO-8859-1')
                : '';

            fputcsv($output, $line, ';');
        }

        fclose($output);
        exit;
    }

    /**
     * Liste des participants à un jeu ayant un billet mais pas encore de personnage.
     */
    #[Route('/{gn}/participants/withoutperso', name: 'participants.withoutperso')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function participantsWithoutPersoAction(#[MapEntity] Gn $gn): Response
    {
        $participants = $gn->getParticipantsWithoutPerso();

        return $this->render('gn/participantswithoutperso.twig', [
            'gn' => $gn,
            'participants' => $participants,
        ]);
    }

    /**
     * Liste des participants à un jeu n'ayant pas encore de personnage au format CSV.
     */
    #[Route('/{gn}/participants/withoutperso/csv', name: 'participants.withoutperso.csv')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function participantsWithoutPersoCSVAction(
        Request $request,
        EntityManagerInterface $entityManager,
        Gn $gn,
    ): void {
        $participants = $gn->getParticipantsWithoutPerso();

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename=eveoniris_participants_sans_perso_' . date('Ymd') . '.csv');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        assert($output !== false);

        // header
        fputcsv(
            $output,
            [
                'Nom',
                'Prénom',
                'Email',
            ],
            ';',
        );

        foreach ($participants as $participant) {
            $line = [];

            $line[] = $participant->getUser() && $participant->getUser()->getEtatCivil()
                ? mb_convert_encoding((string) $participant->getUser()->getEtatCivil()->getNom(), 'ISO-8859-1')
                : '';
            $line[] = $participant->getUser() && $participant->getUser()->getEtatCivil()
                ? mb_convert_encoding((string) $participant->getUser()->getEtatCivil()->getPrenom(), 'ISO-8859-1')
                : '';
            $line[] = $participant->getUser()
                ? mb_convert_encoding((string) $participant->getUser()->getEmail(), 'ISO-8859-1')
                : '';

            fputcsv($output, $line, ';');
        }

        fclose($output);
        exit;
    }

    /**
     * Fiche de personnage d'un participant au GN.
     */
    #[Route('/{gn}/personnage', name: 'personnage')]
    #[IsGranted(new MultiRolesExpression(Role::USER), message: 'You are not allowed to access to this.')]
    public function personnageAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Gn $gn,
        Environment $twig,
    ): RedirectResponse|Response {
        $participant = $this->getUser()?->getParticipant($gn);
        $personnage = $participant?->getPersonnage();

        if (!$personnage) {
            $this->addFlash('error', "Vous n'avez pas encore de personnage.");

            return $this->redirectToRoute(
                'gn.detail',
                [
                    'gn' => $gn->getId(),
                ],
                303,
            );
        }

        $lois = $entityManager->getRepository(Loi::class)->findAll();
        $descendants = $entityManager->getRepository(Personnage::class)->findDescendants($personnage);
        $titre = $entityManager->getRepository(Personnage::class)->findTitre($personnage->getRenomme());

        $tab = $request->query->get('tab', 'general');
        if (!$twig->getLoader()->exists('personnage/fragment/tab_' . $tab . '.twig')) {
            $tab = 'general';
        }

        return $this->render('personnage/detail.twig', [
            'personnage' => $personnage,
            'participant' => $participant,
            'lois' => $lois,
            'descendants' => $descendants,
            'titre' => $titre,
            'tab' => $tab,
        ]);
    }

    /**
     * Les personnages present pendant le jeu.
     */
    #[Route('/{gn}/personnages', name: 'personnages')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA), message: 'You are not allowed to access to this.')]
    public function personnagesAction(
        Request $request,
        #[MapEntity]
        Gn $gn,
        PersonnageService $personnageService,
        GnRepository $gnRepository,
    ): Response {
        return $this->render('personnage/list.twig', $personnageService->getSearchViewParameters(
            $request,
            'gn.personnages',
            ['gn' => $gn->getId()],
            [
                'colId',
                'colStatut',
                'colNom',
                'colClasse',
                'colGroupe',
                'colUser',
                'colRenommee',
                'colHeroisme',
                'colXp',
                'colHasAnomalie',
            ],
            [
                'displayAdminToolbar' => false,
                'breadcrumb' => [
                    [
                        'name' => 'Liste des grandeurs natures',
                        'route' => $this->generateUrl('gn.list'),
                    ],
                    [
                        'name' => $gn->getLabel(),
                        'route' => $this->generateUrl('gn.detail', ['gn' => $gn->getId()]),
                    ],
                    [
                        'name' => 'Personnages participants à ce GN',
                    ],
                ],
            ],
            null,
            $gnRepository->getPersonnages($gn),
        ));
    }

    /**
     * Liste des pnjs prévu sur le jeu.
     */
    #[Route('/{gn}/pnjs', name: 'pnjs')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function pnjsAction(#[MapEntity] Gn $gn): Response
    {
        $pnjs = $gn->getParticipantsPnj();

        return $this->render('gn/pnjs.twig', [
            'pnjs' => $pnjs,
            'gn' => $gn,
        ]);
    }

    #[Route('/{gn}/groupes/enveloppes', name: 'groupes.enveloppes')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA), message: 'You are not allowed to access to this.')]
    public function printAllAction(
        #[MapEntity]
        Gn $gn,
        GroupeService $groupeService,
        PersonnageService $personnageService,
        PrintService $printService,
    ): Response {
        // On ne conserve que les identifiants : le rendu se fait groupe par groupe
        // avec vidage de l'EntityManager (cf. PrintService), pour borner la mémoire
        // (les synthèses hydratent de nombreuses entités transitoires par participant).
        $groupeGnIds = [];
        foreach ($gn->getGroupeGns() as $groupeGn) {
            $groupeGnIds[] = $groupeGn->getId();
        }

        return $printService->streamFragments(
            $groupeGnIds,
            fn (int $id): ?GroupeGn => $this->entityManager->find(GroupeGn::class, $id),
            static fn (GroupeGn $groupeGn): array => [
                'groupe' => $groupeGn->getGroupe(),
                'richesse' => $groupeService->computeSyntheseRichesse($groupeGn->getGroupe(), $personnageService, $groupeGn),
                'ressources' => $groupeService->computeSyntheseRessources($groupeGn->getGroupe(), $personnageService, $groupeGn),
                'ingredients' => $groupeService->computeSyntheseIngredients($groupeGn->getGroupe(), $personnageService, $groupeGn),
                'extends' => false,
            ],
            'groupe/fragment/printAllGroupe.twig',
            'Enveloppes groupes',
        );
    }

    /**
     * Impression fiche de perso pour le gn.
     */
    #[Route('/{gn}/printInter', name: 'print.inter')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function printInterAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Gn $gn,
    ): Response {
        $participants = $gn->getParticipantsInterGN();
        $quetes = new ArrayCollection();

        return $this->render('gn/printInter.twig', [
            'participants' => $participants,
            'quetes' => $quetes,
        ]);
    }

    /**
     * Impression fiche de perso pour le gn.
     */
    #[Route('/{gn}/printPerso', name: 'print.perso')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function printPersoAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        Gn $gn,
    ): Response {
        $participants = $gn->getParticipantsWithBillet();
        $quetes = new ArrayCollection();

        return $this->render('gn/printPerso.twig', [
            'gn' => $gn,
            'participants' => $participants,
            'quetes' => $quetes,
        ]);
    }

    /**
     * Impression batch des cartes alchimiste/herboriste pour un GN.
     */
    #[Route('/{gn}/cartes-alchimie', name: 'cartes.alchimie')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function cartesAlchimieAction(
        #[MapEntity]
        Gn $gn,
        CarteAlchimisteService $carteAlchimisteService,
    ): Response {
        return $this->render('gn/cartes_alchimie.twig', [
            'gn' => $gn,
            'cartes' => $carteAlchimisteService->getCartesForGn($gn),
        ]);
    }

    /**
     * Liste des personnages renommé prévu sur le jeu.
     */
    #[Route('/{gn}/renom', name: 'renom')]
    #[IsGranted('ROLE_USER', message: 'You are not allowed to access tho this page.')]
    public function renomAction(Request $request, EntityManagerInterface $entityManager, #[MapEntity] Gn $gn): Response
    {
        // trouver tous les personnages participants au prochain GN et ayant une renommé supérieur à 10
        $personnages = $gn->getPersonnagesRenom(10);

        return $this->render('gn/renom.twig', [
            'personnages' => $personnages,
            'gn' => $gn,
        ]);
    }

    /**
     * Import des fiches retour de jeu de groupe depuis un CSV ou Excel.
     */
    #[Route('/{gn}/fiche-retour/import', name: 'fiche_retour.import')]
    #[IsGranted('ROLE_WARGAME')]
    public function ficheRetourImportAction(
        Request $request,
        #[MapEntity]
        Gn $gn,
        FicheRetourGroupeImportService $importService,
    ): RedirectResponse|Response {
        $form = $this->createForm(FicheRetourGroupeImportType::class)->add('importer', SubmitType::class, ['label' => 'Importer']);

        $form->handleRequest($request);

        $result = null;
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var \Symfony\Component\HttpFoundation\File\UploadedFile $file */
            $file = $form->get('fichier')->getData();
            /** @var \App\Entity\User $user */
            $user = $this->getUser();

            $result = $importService->import($file, $gn, $user);

            if (0 === $result['skipped'] && empty($result['warnings'])) {
                $this->addFlash('success', sprintf('%d fiche(s) importée(s) avec succès.', $result['imported']));
            } else {
                $this->addFlash('warning', sprintf('%d importée(s), %d ignorée(s). Voir les détails ci-dessous.', $result['imported'], $result['skipped']));
            }
        }

        return $this->render('gn/fiche_retour_import.twig', [
            'gn' => $gn,
            'form' => $form->createView(),
            'result' => $result,
        ]);
    }

    #[Route('/{gn}/fiche-retour/template', name: 'fiche_retour.template')]
    #[IsGranted('ROLE_WARGAME')]
    public function ficheRetourTemplateAction(
        #[MapEntity]
        Gn $gn,
    ): Response {
        $columns = [
            'Submitted at',
            'Groupe concerné',
            'Nb de Pièces d\'argent',
            'Nb de Pièces d\'Or',
            'Nb total d\'ingrédients',
            'Nb total de potions',
            'Armement',
            'Chevaux',
            'Fruits légumes',
            'M simples',
            'Sel',
            'Bétail',
            'Coton',
            'Gemmes',
            'Moutons',
            'Soie',
            'Bois',
            'Esclaves',
            'Ivoire',
            'Pierre',
            'Teinture',
            'Céréales',
            'Fourrures',
            'M précieux',
            'Poisson',
            'Vin',
            'Commentaire concernant l\'enveloppe',
        ];

        $rows = [
            $columns,
            array_merge(['2026-06-01 14:00:00', '21 Argos'], array_fill(0, 24, '0'), ['Exemple commentaire groupe 21']),
            array_merge(['2026-06-01 14:00:00', '5 Koth'], [10, 3, 2, 1, 0, 2, 5, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], ['']),
        ];

        $response = new StreamedResponse(static function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            if (false === $handle) {
                return;
            }
            fprintf($handle, "\xEF\xBB\xBF"); // BOM UTF-8
            foreach ($rows as $row) {
                fputcsv($handle, $row, ',', '"');
            }
            fclose($handle);
        });

        $filename = sprintf('modele_fiche_retour_%s.csv', $gn->getId());
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="%s"', $filename));

        return $response;
    }

    #[Route('/{gn}/update', name: 'update')]
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access tho this page.')]
    public function updateAction(
        Request $request,
        GnRepository $gnRepository,
        #[MapEntity]
        Gn $gn,
    ): RedirectResponse|Response {
        if ($gn->getDateJeu() === null) {
            $lastGn = $gnRepository->createQueryBuilder('g')->where('g.date_jeu is NOT NULL')->orderBy('g.date_jeu', 'DESC')->setMaxResults(1)->getQuery()->getOneOrNullResult();

            if ($lastGn?->getDateJeu()) {
                $gn->setDateJeu($lastGn->getDateJeu());
            }
        }

        $form = $this->createForm(GnType::class, $gn)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $gn = $form->getData();
            $this->entityManager->persist($gn);
            $this->entityManager->flush();
            $this->addFlash('success', 'Le gn a été mis à jour.');

            return $this->redirectToRoute('gn.list');
        }

        return $this->render('gn/update.twig', [
            'gn' => $gn,
            'form' => $form->createView(),
            'verrous' => $gnRepository->compterVerrous($gn),
        ]);
    }

    /**
     * Bascule manuelle du niveau de verrouillage des groupes du GN (admins seulement) : ouvert, souple, strict.
     */
    #[Route('/{gn}/verrou-niveau', name: 'verrou.niveau', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function verrouNiveauAction(
        Request $request,
        GnLockService $gnLockService,
        #[MapEntity]
        Gn $gn,
    ): RedirectResponse {
        if (!$this->isCsrfTokenValid('gn_verrou_' . $gn->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $niveau = (string) $request->request->get('niveau');
        match ($niveau) {
            'strict' => $gnLockService->verrouillerStrict($gn),
            'souple' => $this->passerEnSouple($gnLockService, $gn),
            'ouvert' => $gnLockService->deverrouiller($gn),
            default => throw $this->createNotFoundException('Niveau de verrouillage inconnu.'),
        };

        $this->log(['gn' => $gn->getId(), 'label' => $gn->getLabel(), 'niveau' => $niveau], LogActionType::GN_VERROU_NIVEAU);
        $this->entityManager->flush();
        $this->addFlash('success', \sprintf('Groupes du GN : niveau « %s » appliqué.', $niveau));

        return $this->redirectToRoute('gn.update', ['gn' => $gn->getId()], 303);
    }

    /** Souple : verrouille les groupes ouverts et relâche le niveau strict. */
    private function passerEnSouple(GnLockService $gnLockService, Gn $gn): void
    {
        $gnLockService->verrouillerSouple($gn);
        $gnLockService->assouplir($gn);
    }
}
