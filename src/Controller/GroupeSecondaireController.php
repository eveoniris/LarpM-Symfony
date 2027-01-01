<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Membre;
use App\Entity\Message;
use App\Entity\Personnage;
use App\Entity\Postulant;
use App\Entity\SecondaryGroup;
use App\Entity\SecondaryGroupBackground;
use App\Entity\User;
use App\Enum\Role;
use App\Form\GroupeSecondaire\GroupeSecondaireMaterielType;
use App\Form\GroupeSecondaire\GroupeSecondaireNewMembreType;
use App\Form\GroupeSecondaire\GroupeSecondairePostulerType;
use App\Form\GroupeSecondaire\GroupeSecondaireType;
use App\Form\MessageType;
use App\Manager\GroupeManager;
use App\Repository\SecondaryGroupRepository;
use App\Service\MailService;
use App\Service\PagerService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Service\Attribute\Required;

#[IsGranted('ROLE_USER')]
class GroupeSecondaireController extends AbstractController
{
    private MailService $mailer;

    /** Injection par mutateur : le constructeur est celui, partagé, d'AbstractController. */
    #[Required]
    public function setMailer(MailService $mailer): void
    {
        $this->mailer = $mailer;
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/postulant/{postulant}/accept', name: 'groupeSecondaire.postulant.accept', requirements: ['postulant' => Requirement::DIGITS], methods: ['POST'])]
    #[Route('/groupeTransverse/{groupeSecondaire}/postulant/{postulant}/accept', name: 'groupeTransverse.postulant.accept', requirements: ['postulant' => Requirement::DIGITS], methods: ['POST'])]
    public function acceptPostulantAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        #[MapEntity]
        Postulant $postulant,
    ): Response {
        $this->canManageGroup($groupeSecondaire);
        $this->assertPostulantDuGroupe($groupeSecondaire, $postulant);

        if (!$this->isCsrfTokenValid('postulant_accept_' . $postulant->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $personnage = $postulant->getPersonnage();

        $membre = new Membre();
        $membre->setPersonnage($personnage);
        $membre->setSecondaryGroup($groupeSecondaire);
        $membre->setSecret(false);

        if ($groupeSecondaire->isMembre($personnage)) {
            $this->addFlash('warning', 'le personnage est déjà membre du groupe transverse.');
        } else {
            $this->entityManager->persist($membre);
            $this->entityManager->remove($postulant);
            $this->entityManager->flush();

            $destinataire = $postulant->getPersonnage()->getUser();
            if (null !== $destinataire) {
                $this->mailer->newMessage(
                    $destinataire,
                    \sprintf('Votre candidature pour rejoindre le groupe %s a été acceptée', $groupeSecondaire->getLabel()),
                    'Acceptation de votre candidature',
                    $this->getUser(),
                );
            }

            $this->addFlash('success', 'la candidature a été accepté.');
        }

        return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
    }

    protected function canManageGroup(?SecondaryGroup $secondaryGroup = null): void
    {
        $this->hasAccess($secondaryGroup, lowestCan: self::CAN_MANAGE);
    }

    /**
     * @param array<int, Role> $roles
     */
    protected function hasAccess(
        ?SecondaryGroup $secondaryGroup = null,
        array $roles = [Role::ROLE_GROUPE_TRANSVERSE],
        string $lowestCan = self::CAN_READ,
    ): void {
        $this->loadAccess($secondaryGroup, $roles);
        $this->checkHasAccess($roles, fn () => $this->can($lowestCan));
    }

    /**
     * @param array<int, Role> $roles
     */
    protected function loadAccess(
        ?SecondaryGroup $secondaryGroup = null,
        array $roles = [Role::ROLE_GROUPE_TRANSVERSE],
    ): void {
        $isAdmin = false;
        foreach ($roles as $role) {
            if (!$this->isGranted($role->value)) {
                continue;
            }

            $isAdmin = true;
        }

        $isResponsable = false;
        $isMembre = false;
        $canReadSecret = false;
        $canReadPrivate = false;
        if ($secondaryGroup) {
            $personnageCourant = $this->getPersonnage();
            $isResponsable = null !== $personnageCourant && $personnageCourant->getId() === $secondaryGroup->getPersonnage()?->getId();

            if (!$isResponsable && !$isAdmin) {
                /** @var Membre $membre */
                foreach ($secondaryGroup->getMembres() as $membre) {
                    if (null !== $personnageCourant && $membre->getPersonnage()->getId() === $personnageCourant->getId()) {
                        $isMembre = true;
                        $canReadSecret = $membre->getSecret();
                        $canReadPrivate = (bool) $membre->isPrivate();
                    }
                }
            }
        }

        $this->setCan(self::IS_ADMIN, $isAdmin);
        $this->setCan(self::IS_MEMBRE, $isMembre || $isResponsable);
        $this->setCan(self::CAN_MANAGE, $isResponsable || $isAdmin);
        $this->setCan(self::CAN_READ_PRIVATE, $isResponsable || $canReadSecret || $isAdmin || $canReadPrivate);
        $this->setCan(self::CAN_READ_SECRET, $isResponsable || $isAdmin || $canReadSecret);
        $this->setCan(self::CAN_WRITE, $isResponsable || $isAdmin);
        $this->setCan(self::CAN_READ, $isMembre || $this->can(self::CAN_READ));
    }

    /**
     * Ajoute un groupe transverse.
     */
    #[IsGranted(Role::ROLE_GROUPE_TRANSVERSE->value)]
    #[Route('/groupeSecondaire/add', name: 'groupeSecondaire.add')]
    #[Route('/groupeTransverse/add', name: 'groupeTransverse.add')]
    public function adminAddAction(Request $request): RedirectResponse|Response
    {
        $groupeSecondaire = new SecondaryGroup();

        $form = $this->createForm(GroupeSecondaireType::class, $groupeSecondaire)->add('save', SubmitType::class, [
            'label' => 'Sauvegarder',
        ])->add('save_continue', SubmitType::class, ['label' => 'Sauvegarder & continuer']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupeSecondaire = $form->getData();
            $this->entityManager->persist($groupeSecondaire);
            $this->entityManager->flush();

            /**
             * Ajoute le responsable du groupe dans le groupe s'il n'y est pas déjà.
             */
            $personnage = $groupeSecondaire->getResponsable();
            if ($personnage && !$groupeSecondaire->isMembre($personnage)) {
                $membre = new Membre();
                $membre->setPersonnage($personnage);
                $membre->setSecondaryGroup($groupeSecondaire);
                $membre->setSecret(false);
                $this->entityManager->persist($membre);
                $this->entityManager->flush();
                $groupeSecondaire->addMembre($membre);
            }

            $this->entityManager->persist($groupeSecondaire);
            $this->entityManager->flush();

            $this->addFlash('success', 'Le groupe transverse a été ajouté.');

            if ($form->get('save') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save')->isClicked()) {
                return $this->redirectToRoute('groupeSecondaire.list', [], 303);
            }
            if ($form->get('save_continue') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('save_continue')->isClicked()) {
                return $this->redirectToRoute('groupeSecondaire.add', [], 303);
            }
        }

        return $this->render('groupeSecondaire/add.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/contact', name: 'groupeSecondaire.contact')]
    #[Route('/groupeTransverse/{groupeSecondaire}/contact', name: 'groupeTransverse.contact')]
    public function contactLeaderAction(Request $request, #[MapEntity] SecondaryGroup $groupeSecondaire): Response
    {
        $this->loadAccess($groupeSecondaire);

        if ($groupeSecondaire->isSecret() && !$this->can(self::IS_MEMBRE)) {
            $this->addFlash('error', 'Ce groupe ne peut pas être contacté.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        $responsable = $groupeSecondaire->getPersonnage();
        if (!$responsable) {
            $this->addFlash('error', 'Ce groupe ne peut pas être contacté.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        $personnage = $this->getPersonnage();
        if (!$personnage) {
            $this->addFlash('error', 'Vous devez avoir un personnage actif pour contacter le groupe.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        $message = new Message();
        $message->setTitle('Message pour le responsable du groupe ' . $groupeSecondaire->getLabel());
        $message->setUserRelatedByAuteur($this->getUser());
        $message->setUserRelatedByDestinataire($responsable->getUser());
        $message->setCreationDate(new DateTime('NOW'));
        $message->setUpdateDate(new DateTime('NOW'));

        $form = $this->createForm(MessageType::class, $message)->add('envoyer', SubmitType::class, [
            'label' => 'Envoyer votre message',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $message = $form->getData();

            $this->entityManager->persist($message);
            $this->entityManager->flush();

            $this->mailer->notify($message);

            $this->addFlash('success', 'Votre message a été envoyé au joueur concerné.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        return $this->render('groupeSecondaire/contact.twig', [
            'groupeSecondaire' => $groupeSecondaire,
            'personnage' => $personnage,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/contact/membre/{membre}', name: 'groupeSecondaire.contact.membre', requirements: ['membre' => Requirement::DIGITS])]
    #[Route('/groupeTransverse/{groupeSecondaire}/contact/membre/{membre}', name: 'groupeTransverse.contact.membre', requirements: ['membre' => Requirement::DIGITS])]
    public function contactMembreAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        #[MapEntity]
        Membre $membre,
    ): Response {
        $this->loadAccess($groupeSecondaire);
        $this->assertMembreDuGroupe($groupeSecondaire, $membre);

        $personnage = $this->getPersonnage();
        if (!$personnage) {
            $this->addFlash('error', 'Vous devez avoir un personnage actif pour contacter ce membre.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        if (!$groupeSecondaire->isMembre($personnage) && !$this->can(self::CAN_READ)) {
            $this->addFlash('error', 'Vous devez être membre pour contacter un autre membre.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        $message = new Message();
        $message->setTitle('Message du membre du groupe ' . $groupeSecondaire->getLabel());
        $message->setUserRelatedByAuteur($this->getUser());
        $message->setUserRelatedByDestinataire($membre->getPersonnage()->getUser());
        $message->setCreationDate(new DateTime('NOW'));
        $message->setUpdateDate(new DateTime('NOW'));

        $form = $this->createForm(MessageType::class, $message)->add('envoyer', SubmitType::class, [
            'label' => 'Envoyer votre message',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $message = $form->getData();

            $this->entityManager->persist($message);
            $this->entityManager->flush();

            $this->mailer->notify($message);

            $this->addFlash('success', 'Votre message a été envoyé au membre concerné.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        return $this->render('groupeSecondaire/contact.twig', [
            'groupeSecondaire' => $groupeSecondaire,
            'personnage' => $personnage,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Onglet affiché par `groupeSecondaire.detail` (ancienne URL). Les autres : `groupeSecondaire.detail.tab`.
     */
    public const DETAIL_TAB_DEFAULT = 'presentation';

    #[Route('/groupeSecondaire/{groupeSecondaire}/detail', name: 'groupeSecondaire.detail', defaults: ['tab' => self::DETAIL_TAB_DEFAULT])]
    #[Route('/groupeTransverse/{groupeSecondaire}/detail', name: 'groupeTransverse.detail', defaults: ['tab' => self::DETAIL_TAB_DEFAULT])]
    #[Route('/groupeSecondaire/{groupeSecondaire}/detail/{tab}', name: 'groupeSecondaire.detail.tab', requirements: [
        'tab' => 'presentation|membres|suivi|postulants|scenarisation|emails|backgrounds|documents',
    ])]
    #[Route('/groupeTransverse/{groupeSecondaire}/detail/{tab}', name: 'groupeTransverse.detail.tab', requirements: [
        'tab' => 'presentation|membres|suivi|postulants|scenarisation|emails|backgrounds|documents',
    ])]
    public function detailAction(
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        SecondaryGroupRepository $repository,
        string $tab = self::DETAIL_TAB_DEFAULT,
    ): Response {
        // Les onglets qui listent les membres les chargent d'un coup (personnage et joueur), avant le calcul des accès.
        if (\in_array($tab, ['membres', 'suivi', 'emails'], true)) {
            $repository->findWithMembres($groupeSecondaire->getId(), 'membres' === $tab && $groupeSecondaire->isReligion());
        }

        $this->hasAccess($groupeSecondaire);

        if ($groupeSecondaire->isSecret() && !$this->can(self::IS_MEMBRE)) {
            $this->addFlash('error', "Vous n'êtes pas membres");

            return $this->redirectToRoute('groupeSecondaire.list', ['groupeSecondaire'], 303);
        }

        $allowedTabs = $this->getDetailTabs();
        if (!isset($allowedTabs[$tab])) {
            $this->addFlash('warning', "Vous n'avez pas accès à cet onglet.");

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        $gn = GroupeManager::getGnActif($this->entityManager);
        $canSeeMembres = $this->canSeeMembres($groupeSecondaire);

        $context = [
            'tab' => $tab,
            'canSeeMembres' => $canSeeMembres,
            'currentPersonnageId' => $this->getPersonnage()?->getId(),
            'tabCounts' => [],
        ];

        $membresRows = [];
        $inscriptions = [];
        $membresLoaded = \in_array($tab, ['membres', 'suivi', 'emails'], true);
        if ($membresLoaded) {
            $membresRows = $canSeeMembres ? $this->buildMembresRows($groupeSecondaire) : [];
            $personnageIds = array_map(static fn (array $row): int => (int) $row['personnage']->getId(), $membresRows);
            // Le suivi par GN calcule ses propres participations.
            $inscriptions = $gn && 'suivi' !== $tab ? $repository->findInscriptions($gn, $personnageIds) : [];
        }

        if ($canSeeMembres) {
            $context['tabCounts']['membres'] = $membresLoaded
                ? \count($membresRows)
                : $repository->countMembres($groupeSecondaire);
        }

        if (isset($allowedTabs['postulants'])) {
            $context['tabCounts']['postulants'] = $repository->countPostulants($groupeSecondaire);
        }

        switch ($tab) {
            case 'presentation':
                $personnage = $this->getPersonnage();
                $isPostulant = $personnage && $repository->hasPostulant($groupeSecondaire, $personnage);
                $context['isPostulant'] = $isPostulant;
                $context['canPostuler'] = $personnage && !$groupeSecondaire->isSecret() && !$this->can(self::IS_MEMBRE) && !$isPostulant && !$repository->hasMembre($groupeSecondaire, $personnage);
                $context['canContacterChef'] = $groupeSecondaire->getResponsable() && $personnage && $personnage->getId() !== $groupeSecondaire->getResponsable()->getId();
                break;
            case 'membres':
                $context['membresRows'] = $membresRows;
                $context['inscriptions'] = $inscriptions;
                $participationsGn = $repository->findParticipationsGn(array_map(static fn (array $row): int => (int) $row['personnage']->getId(), $membresRows));
                $context['participationsGn'] = $participationsGn['participations'];
                $context['gnsFiltre'] = $participationsGn['gns'];
                break;
            case 'suivi':
                $context['membresRows'] = $membresRows;
                $context['suiviGns'] = $this->buildSuiviParGn($membresRows, $repository);
                break;
            case 'postulants':
                $postulants = $repository->findPostulants($groupeSecondaire, $groupeSecondaire->isReligion());
                $context['postulants'] = $postulants;
                $context['inscriptions'] = $gn
                    ? $repository->findInscriptions($gn, array_map(static fn (Postulant $postulant): int => (int) $postulant->getPersonnage()->getId(), $postulants))
                    : [];
                break;
            case 'backgrounds':
                $context['backgrounds'] = $this->getBackgroundsVisibles($groupeSecondaire, $repository);
                break;
            case 'documents':
                $context['documents'] = $groupeSecondaire->getDocuments();
                break;
            case 'scenarisation':
                $context['intrigues'] = $repository->findIntrigues($groupeSecondaire);
                break;
            case 'emails':
                // Calculés une seule fois pour les deux listes.
                $emails = [];
                $emailsGn = [];
                foreach ($membresRows as $row) {
                    $email = $row['personnage']->getUser()?->getEmail();
                    if (!$email) {
                        continue;
                    }

                    $emails[] = $email;
                    if (\array_key_exists((int) $row['personnage']->getId(), $inscriptions)) {
                        $emailsGn[] = $email;
                    }
                }
                $context['emails'] = $emails;
                $context['emailsGn'] = $emailsGn;
                break;
        }

        return $this->render('groupeSecondaire/detail.twig', [
            ...$this->buildContextDetailTwig($groupeSecondaire),
            'gn' => $gn,
            'tabs' => $allowedTabs,
            ...$context,
        ]);
    }

    /**
     * Le chef et les membres ayant accès voient les membres, sauf dans un groupe anonyme où seul le chef les voit.
     */
    private function canSeeMembres(SecondaryGroup $groupeSecondaire): bool
    {
        return $this->can(self::CAN_READ) && (!$groupeSecondaire->isPrivate() || $this->can(self::CAN_MANAGE));
    }

    /**
     * Backgrounds du groupe que l'utilisateur courant peut lire, selon leur niveau de visibilité.
     *
     * @return list<SecondaryGroupBackground>
     */
    private function getBackgroundsVisibles(SecondaryGroup $groupeSecondaire, SecondaryGroupRepository $repository): array
    {
        $personnage = $this->getPersonnage();
        $isResponsable = null !== $personnage && $personnage->getId() === $groupeSecondaire->getResponsable()?->getId();
        $isMembre = null !== $personnage && ($isResponsable || $repository->hasMembre($groupeSecondaire, $personnage));
        $isScenariste = $this->isGranted(Role::SCENARISTE->value);
        $user = $this->getUser();

        return array_values(
            $groupeSecondaire
                ->getBackgrounds()
                ->filter(static fn (SecondaryGroupBackground $background): bool => $background->isVisibleFor($isScenariste, $isMembre, $isResponsable, $user instanceof User ? $user : null))
                ->toArray(),
        );
    }

    /**
     * Onglets accessibles à l'utilisateur courant (clé => libellé).
     *
     * @return array<string, string>
     */
    private function getDetailTabs(): array
    {
        $tabs = ['presentation' => 'Présentation', 'membres' => 'Membres', 'suivi' => 'Suivi par GN', 'backgrounds' => 'Background'];

        // Documents internes : réservés aux membres, à la scénarisation et aux administrateurs.
        if ($this->can(self::IS_MEMBRE) || $this->can(self::IS_ADMIN) || $this->isGranted(Role::SCENARISTE->value)) {
            $tabs['documents'] = 'Documents';
        }

        if ($this->can(self::CAN_MANAGE) || $this->can(self::CAN_READ_SECRET)) {
            $tabs['postulants'] = 'Postulants';
        }

        if ($this->can(self::CAN_MANAGE)) {
            $tabs['emails'] = 'E-mails';
        }

        // Onglet réservé (rôle scénarisation) : en dernier, pour fermer la liste.
        if ($this->can(self::IS_ADMIN)) {
            $tabs['scenarisation'] = 'Scénarisation';
        }

        return $tabs;
    }

    /**
     * Lignes de la liste des membres : le chef en premier (même s'il n'est pas dans la liste des membres), puis les autres.
     *
     * @return list<array{personnage: Personnage, membre: ?Membre, isChef: bool}>
     */
    private function buildMembresRows(SecondaryGroup $groupeSecondaire): array
    {
        $chef = $groupeSecondaire->getResponsable();
        $rows = [];
        if ($chef) {
            $rows[] = ['personnage' => $chef, 'membre' => null, 'isChef' => true];
        }

        /** @var Membre $membre */
        foreach ($groupeSecondaire->getMembres() as $membre) {
            $personnage = $membre->getPersonnage();
            if ($chef && $personnage->getId() === $chef->getId()) {
                continue;
            }

            $rows[] = ['personnage' => $personnage, 'membre' => $membre, 'isChef' => false];
        }

        return $rows;
    }

    /**
     * Pour chaque GN auquel au moins un membre actuel a participé : les membres présents et les absents.
     * Calculé d'après les billets ; les anciens membres n'apparaissent pas.
     *
     * @param list<array{personnage: Personnage, membre: ?Membre, isChef: bool}> $membresRows
     *
     * @return list<array{id: int, label: string, presents: list<Personnage>, absents: list<Personnage>}>
     */
    private function buildSuiviParGn(array $membresRows, SecondaryGroupRepository $repository): array
    {
        $personnages = array_column($membresRows, 'personnage');
        ['participations' => $participations, 'gns' => $gns] = $repository->findParticipationsGn(array_map(static fn (Personnage $personnage): int => (int) $personnage->getId(), $personnages));

        $suivi = [];
        foreach ($gns as $gnId => $label) {
            $presents = [];
            $absents = [];
            foreach ($personnages as $personnage) {
                if (\in_array($gnId, $participations[(int) $personnage->getId()] ?? [], true)) {
                    $presents[] = $personnage;
                } else {
                    $absents[] = $personnage;
                }
            }

            $suivi[] = ['id' => $gnId, 'label' => $label, 'presents' => $presents, 'absents' => $absents];
        }

        return $suivi;
    }

    /**
     * Construit le contexte pour la page détail de groupe secondaire (pour les orgas).
     *
     * @param array<string, mixed>|null $extraParameters
     *
     * @return array<string, mixed>
     */
    public function buildContextDetailTwig(SecondaryGroup $groupeSecondaire, ?array $extraParameters = null): array
    {
        $result = [
            'groupeSecondaire' => $groupeSecondaire,
            'gn' => GroupeManager::getGnActif($this->entityManager),
        ];

        if (null === $extraParameters) {
            return $result;
        }

        return [...$result, ...$extraParameters];
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/postuler', name: 'groupeSecondaire.postuler')]
    #[Route('/groupeTransverse/{groupeSecondaire}/postuler', name: 'groupeTransverse.postuler')]
    public function groupeSecondairePostulerAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
    ): RedirectResponse|Response {
        if ($groupeSecondaire->isSecret()) {
            $this->addFlash('error', 'Par Crom! On ne postule pas ici ! On est uniquement convié par qui de droit !');

            return $this->redirectToRoute('groupeSecondaire.list', [], 303);
        }

        $personnage = $this->getPersonnage();

        if (!$personnage) {
            $this->addFlash('error', 'Vous devez avoir créé un personnage et le choisir comme personnage actif avant de postuler à un groupe transverse!');

            return $this->redirectToRoute('user.detail', ['user' => $this->getUser()?->getId()], 303);
        }

        /*
         * Si le joueur est déjà postulant dans ce groupe, refuser la demande
         */
        if ($groupeSecondaire->isPostulant($personnage)) {
            $this->addFlash('error', 'Vous avez déjà postulé dans ce groupe. Inutile d\'en refaire la demande.');

            return $this->redirectToRoute('groupeSecondaire.list', [], 303);
        }

        /*
         * Si le joueur est déjà membre de ce groupe, refUser la demande
         */
        if ($groupeSecondaire->isMembre($personnage)) {
            $this->addFlash('error', 'Vous êtes déjà membre de ce groupe. Inutile d\'en refaire la demande.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        $form = $this->createForm(GroupeSecondairePostulerType::class)->add('postuler', SubmitType::class, [
            'label' => 'Postuler',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            if (empty($data['explanation'])) {
                $this->addFlash('error', 'Vos devez remplir le champ Explication.');
            } else {
                $postulant = new Postulant();
                $postulant->setPersonnage($personnage);
                $postulant->setSecondaryGroup($groupeSecondaire);
                $postulant->setExplanation($data['explanation']);
                $postulant->setWaiting(false);

                $this->entityManager->persist($postulant);

                // envoi d'un mail au chef du groupe secondaire
                if ($responsable = $groupeSecondaire->getResponsable()) {
                    $message = new Message();
                    $message->setTitle(substr('Candidat - ' . $groupeSecondaire->getLabel(), 0, 255));
                    $message->setUserRelatedByAuteur($this->getUser());
                    $message->setUserRelatedByDestinataire($responsable->getUser());
                    $message->setCreationDate(new DateTime('NOW'));
                    $message->setUpdateDate(new DateTime('NOW'));
                    $message->setText($data['explanation']);

                    $this->entityManager->persist($message);

                    $this->mailer->notify($message);
                }

                $this->entityManager->flush();

                $this->addFlash('success', 'Votre candidature a été enregistrée, et transmise au recruteur.');

                return $this->redirectToRoute('groupeSecondaire.list', [], 303);
            }
        }

        return $this->render('groupeSecondaire/postuler.twig', [
            'groupeSecondaire' => $groupeSecondaire,
            'personnage' => $personnage,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Liste des groupes secondaires (pour les orgas).
     */
    // URL canonique : /groupeTransverse ; /groupeSecondaire reste valable (alias). Les noms de routes groupeSecondaire.* sont conservés.
    #[Route('/groupeTransverse', name: 'groupeSecondaire.list')]
    #[Route('/groupeTransverse', name: 'groupeTransverse.list')]
    #[Route('/groupeSecondaire', name: 'groupeSecondaire.list.alias')]
    public function listAction(
        Request $request,
        PagerService $pagerService,
        SecondaryGroupRepository $secondaryGroupRepository,
    ): Response {
        $this->loadAccess();
        $alias = $secondaryGroupRepository->getAlias();
        $queryBuilder = $secondaryGroupRepository->createQueryBuilder($alias);
        $pagerService->setRequest($request)->setRepository($secondaryGroupRepository)->setLimit(25);

        // If not admin, only groupe where user's personnage are.
        $isAdmin = $this->hasRoles([Role::ROLE_GROUPE_TRANSVERSE]);

        $fetchCollection = false;
        $personnage = $this->getPersonnage();
        if (!$isAdmin && $personnage) {
            $fetchCollection = true; // may have issue with OrderBy but paginator will load result without member in (due to leftjoin(member))
            $queryBuilder = $secondaryGroupRepository->visibleForPersonnage($queryBuilder, (int) $personnage->getId());
        } elseif (!$isAdmin) {
            $queryBuilder = $secondaryGroupRepository->publicOnly($queryBuilder);
        }

        $membershipIds = $personnage ? $secondaryGroupRepository->getMembershipGroupIds((int) $personnage->getId()) : [];
        $postulantIds = $personnage ? $secondaryGroupRepository->getPostulantGroupIds((int) $personnage->getId()) : [];

        return $this->render('groupeSecondaire/list.twig', [
            'pagerService' => $pagerService,
            'paginator' => $secondaryGroupRepository->searchPaginated($pagerService, $queryBuilder, $fetchCollection),
            'membershipIds' => $membershipIds,
            'postulantIds' => $postulantIds,
        ]);
    }

    /**
     * Impression de l'enveloppe du groupe secondaire.
     */
    #[IsGranted(Role::ROLE_GROUPE_TRANSVERSE->value)]
    #[Route('/groupeSecondaire/{groupeSecondaire}/print', name: 'groupeSecondaire.materiel.print')]
    #[Route('/groupeTransverse/{groupeSecondaire}/print', name: 'groupeTransverse.materiel.print')]
    public function materielPrintAction(#[MapEntity] SecondaryGroup $groupeSecondaire): Response
    {
        return $this->render('groupeSecondaire/print.twig', [
            'groupeSecondaire' => $groupeSecondaire,
        ]);
    }

    /**
     * Impression de toutes les enveloppes groupe secondaire.
     */
    #[IsGranted(Role::ROLE_GROUPE_TRANSVERSE->value)]
    #[Route('/groupeSecondaire/printAll', name: 'groupeSecondaire.materiel.printAll')]
    #[Route('/groupeTransverse/printAll', name: 'groupeTransverse.materiel.printAll')]
    public function materielPrintAllAction(SecondaryGroupRepository $secondaryGroupRepository): Response
    {
        $groupeSecondaires = $secondaryGroupRepository->findAll();

        return $this->render('groupeSecondaire/printAll.twig', [
            'groupeSecondaires' => $groupeSecondaires,
        ]);
    }

    /**
     * Mise à jour du matériel necessaire à un groupe secondaire.
     */
    #[IsGranted(Role::ROLE_GROUPE_TRANSVERSE->value)]
    #[Route('/groupeSecondaire/{groupeSecondaire}/materielUpdate', name: 'groupeSecondaire.materiel.update')]
    #[Route('/groupeTransverse/{groupeSecondaire}/materielUpdate', name: 'groupeTransverse.materiel.update')]
    public function materielUpdateAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
    ): RedirectResponse|Response {
        $form = $this->createForm(GroupeSecondaireMaterielType::class, $groupeSecondaire);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupeSecondaire = $form->getData();
            $this->entityManager->persist($groupeSecondaire);
            $this->entityManager->flush();
            $this->addFlash('success', 'Le groupe transverse a été mis à jour.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        return $this->render('groupeSecondaire/materiel.twig', [
            'groupeSecondaire' => $groupeSecondaire,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Ajoute un nouveau membre au groupe secondaire.
     */
    #[Route('/groupeSecondaire/{groupeSecondaire}/addMember', name: 'groupeSecondaire.newMembre')]
    #[Route('/groupeTransverse/{groupeSecondaire}/addMember', name: 'groupeTransverse.newMembre')]
    public function newMembreAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
    ): RedirectResponse|Response {
        $this->canManageGroup($groupeSecondaire);
        $form = $this->createForm(GroupeSecondaireNewMembreType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $personnage = $form->get('personnage')->getData();

            if (!$personnage) {
                $this->addFlash('warning', "Vous n'avez pas de personnage");

                return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
            }

            $membre = new Membre();

            if ($groupeSecondaire->isMembre($personnage)) {
                $this->addFlash('warning', 'le personnage est déjà membre du groupe transverse.');

                return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
            }

            $membre->setPersonnage($personnage);
            $membre->setSecondaryGroup($groupeSecondaire);
            $membre->setSecret(false);

            $this->entityManager->persist($membre);
            $this->entityManager->flush();

            $this->addFlash('success', 'le personnage a été ajouté au groupe transverse.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        return $this->render('groupeSecondaire/newMembre.twig', $this->buildContextDetailTwig($groupeSecondaire, [
            'form' => $form->createView(),
            'isAdmin' => true,
        ]));
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/postulant/{postulant}/response', name: 'groupeSecondaire.postulant.response')]
    #[Route('/groupeTransverse/{groupeSecondaire}/postulant/{postulant}/response', name: 'groupeTransverse.postulant.response')]
    public function postulantResponseAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        #[MapEntity]
        Postulant $postulant,
    ): RedirectResponse|Response {
        $this->canManageGroup($groupeSecondaire);
        $this->assertPostulantDuGroupe($groupeSecondaire, $postulant);

        if (!($destinataire = $postulant->getPersonnage()->getUser())) {
            $this->addFlash('error', "le personnage n'est pas lié à un utilisateur joignable.");

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        $message = new Message();

        $message->setTitle('Réponse à votre candidature');
        $message->setUserRelatedByAuteur($this->getUser());
        $message->setUserRelatedByDestinataire($destinataire);
        $message->setCreationDate(new DateTime('NOW'));
        $message->setUpdateDate(new DateTime('NOW'));

        $form = $this->createForm(MessageType::class, $message)->add('envoyer', SubmitType::class, [
            'label' => 'Envoyer votre réponse',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Message $message */
            $message = $form->getData();
            $message->setText(html_entity_decode($message->getText()));

            $this->entityManager->persist($message);
            $this->entityManager->flush();

            $this->mailer->notify($message);

            $this->addFlash('success', 'Votre message a été envoyé au joueur concerné.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        return $this->render('groupeSecondaire/gestion_response.twig', [
            'groupeSecondaire' => $groupeSecondaire,
            'postulant' => $postulant,
            'form' => $form->createView(),
        ]);
    }

    #[Route('groupeSecondaire/{groupeSecondaire}/postulant/{postulant}/wait', name: 'groupeSecondaire.postulant.wait')]
    #[Route('groupeTransverse/{groupeSecondaire}/postulant/{postulant}/wait', name: 'groupeTransverse.postulant.wait')]
    public function postulantWaitAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        #[MapEntity]
        Postulant $postulant,
    ): RedirectResponse|Response {
        $this->canManageGroup($groupeSecondaire);
        $this->assertPostulantDuGroupe($groupeSecondaire, $postulant);

        $form = $this->createFormBuilder($postulant)->add('envoyer', SubmitType::class, [
            'label' => 'Laisser en attente',
        ])->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $postulant->setWaiting(true);
            $this->entityManager->persist($postulant);
            $this->entityManager->flush();

            // NOTIFY $app['notify']->waitGroupeSecondaire($personnage->getUser(), $groupeSecondaire);

            $this->addFlash('success', 'La candidature reste en attente. Un message a été envoyé au joueur concerné.');

            return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
        }

        return $this->render('groupeSecondaire/gestion_wait.twig', [
            'groupeSecondaire' => $groupeSecondaire,
            'postulant' => $postulant,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/membre/{membre}/remove', name: 'groupeSecondaire.member.remove')]
    #[Route('/groupeTransverse/{groupeSecondaire}/membre/{membre}/remove', name: 'groupeTransverse.member.remove')]
    public function removeMembreAction(
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        #[MapEntity]
        Membre $membre,
    ): Response {
        $this->canManageGroup($groupeSecondaire);
        $this->assertMembreDuGroupe($groupeSecondaire, $membre);

        return $this->genericDelete(
            $membre,
            'Retirer un membre',
            'Le membre a été retiré',
            ['route' => 'groupeSecondaire.detail', 'params' => ['groupeSecondaire' => $groupeSecondaire->getId()]],
            [
                ['route' => $this->generateUrl('groupeSecondaire.list'), 'name' => 'Liste des groupes transverses'],
                [
                    'route' => $this->generateUrl('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()]),
                    'membre' => $membre->getId(),
                    'name' => $membre->getPersonnage()->getPublicName(),
                ],
                ['name' => 'Supprimer un membre'],
            ],
            content: $membre->getPersonnage()->getPublicName(),
        );
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/postulant/{postulant}/remove', name: 'groupeSecondaire.postulant.remove', methods: ['POST'])]
    #[Route('/groupeTransverse/{groupeSecondaire}/postulant/{postulant}/remove', name: 'groupeTransverse.postulant.remove', methods: ['POST'])]
    public function removePostulantAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        #[MapEntity]
        Postulant $postulant,
    ): Response {
        $this->canManageGroup($groupeSecondaire);
        $this->assertPostulantDuGroupe($groupeSecondaire, $postulant);

        if (!$this->isCsrfTokenValid('postulant_remove_' . $postulant->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->entityManager->remove($postulant);
        $this->entityManager->flush();

        $this->addFlash('success', 'la candidature a été supprimée.');

        return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/secretOff/{membre}', name: 'groupeSecondaire.secret.off', methods: ['POST'])]
    #[Route('/groupeTransverse/{groupeSecondaire}/secretOff/{membre}', name: 'groupeTransverse.secret.off', methods: ['POST'])]
    public function secretOffAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        #[MapEntity]
        Membre $membre,
    ): Response {
        return $this->changerAccesSecret($request, $groupeSecondaire, $membre, false, 'Le membre a été rétrogradé');
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/secretOn/{membre}', name: 'groupeSecondaire.secret.on', methods: ['POST'])]
    #[Route('/groupeTransverse/{groupeSecondaire}/secretOn/{membre}', name: 'groupeTransverse.secret.on', methods: ['POST'])]
    public function secretOnAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        #[MapEntity]
        Membre $membre,
    ): Response {
        return $this->changerAccesSecret($request, $groupeSecondaire, $membre, true, 'Le membre a été promu');
    }

    private function changerAccesSecret(
        Request $request,
        SecondaryGroup $groupeSecondaire,
        Membre $membre,
        bool $secret,
        string $message,
    ): Response {
        $this->canManageGroup($groupeSecondaire);
        $this->assertMembreDuGroupe($groupeSecondaire, $membre);

        if (!$this->isCsrfTokenValid('membre_secret_' . $membre->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $membre->setSecret($secret);
        $this->entityManager->flush();

        $this->addFlash('info', $message);

        return $this->redirectToRoute('groupeSecondaire.detail', ['groupeSecondaire' => $groupeSecondaire->getId()], 303);
    }

    private function assertPostulantDuGroupe(SecondaryGroup $groupeSecondaire, Postulant $postulant): void
    {
        if ($postulant->getSecondaryGroup()?->getId() !== $groupeSecondaire->getId()) {
            throw $this->createNotFoundException('Cette candidature ne concerne pas ce groupe.');
        }
    }

    private function assertMembreDuGroupe(SecondaryGroup $groupeSecondaire, Membre $membre): void
    {
        if ($membre->getSecondaryGroup()->getId() !== $groupeSecondaire->getId()) {
            throw $this->createNotFoundException('Ce membre ne fait pas partie du groupe.');
        }
    }

    /** Accorde ou retire à un membre la vue sur les éléments privés du groupe (identité du responsable). */
    #[Route('/groupeSecondaire/{groupeSecondaire}/private/{membre}', name: 'groupeSecondaire.private', methods: ['POST'])]
    #[Route('/groupeTransverse/{groupeSecondaire}/private/{membre}', name: 'groupeTransverse.private', methods: ['POST'])]
    public function privateAction(
        Request $request,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
        #[MapEntity]
        Membre $membre,
    ): Response {
        $this->canManageGroup($groupeSecondaire);

        $this->assertMembreDuGroupe($groupeSecondaire, $membre);

        if (!$this->isCsrfTokenValid('membre_private_' . $membre->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $membre->setPrivate($request->request->getBoolean('private'));
        $this->entityManager->flush();

        $this->addFlash('info', 'L\'accès du membre a été mis à jour');

        return $this->redirectToRoute('groupeSecondaire.detail.tab', ['groupeSecondaire' => $groupeSecondaire->getId(), 'tab' => 'membres'], 303);
    }

    #[Route('/groupeSecondaire/{groupeSecondaire}/update', name: 'groupeSecondaire.update')]
    #[Route('/groupeTransverse/{groupeSecondaire}/update', name: 'groupeTransverse.update')]
    public function updateAction(
        Request $request,
        EntityManagerInterface $entityManager,
        #[MapEntity]
        SecondaryGroup $groupeSecondaire,
    ): RedirectResponse|Response {
        $this->canManageGroup($groupeSecondaire);

        $form = $this->createForm(GroupeSecondaireType::class, $groupeSecondaire)->add('update', SubmitType::class, [
            'label' => 'Sauvegarder',
            'attr' => ['class' => 'btn btn-secondary'],
        ])->add('delete', SubmitType::class, ['label' => 'Supprimer', 'attr' => ['class' => 'btn btn-secondary']]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $groupeSecondaire = $form->getData();

            if ($form->get('update') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('update')->isClicked()) {
                /**
                 * Ajoute le responsable du groupe dans le groupe si il n'y est pas déjà.
                 */
                $personnage = $groupeSecondaire->getResponsable();
                if (!$groupeSecondaire->isMembre($personnage)) {
                    $membre = new Membre();
                    $membre->setPersonnage($personnage);
                    $membre->setSecondaryGroup($groupeSecondaire);
                    $membre->setSecret(false);

                    $entityManager->persist($membre);
                    $entityManager->flush();

                    $groupeSecondaire->addMembre($membre);
                }
                /*
                 * Retire la candidature du responsable si elle existe
                 */
                foreach ($groupeSecondaire->getPostulants() as $postulant) {
                    if ($postulant->getPersonnage()?->getId() !== $personnage->getId()) {
                        continue;
                    }

                    $this->entityManager->remove($postulant);
                }
                $entityManager->persist($groupeSecondaire);
                $entityManager->flush();
                $this->addFlash('success', 'Le groupe transverse a été mis à jour.');
            } elseif ($form->get('delete') instanceof \Symfony\Component\Form\ClickableInterface && $form->get('delete')->isClicked()) {
                \assert($groupeSecondaire instanceof SecondaryGroup);
                foreach ($groupeSecondaire->getBackgrounds() as $background) {
                    $entityManager->remove($background);
                }
                $entityManager->remove($groupeSecondaire);
                $entityManager->flush();
                $this->addFlash('success', 'Le groupe transverse a été supprimé.');
            }

            return $this->redirectToRoute('groupeSecondaire.list');
        }

        return $this->render('groupeSecondaire/update.twig', [
            'groupeSecondaire' => $groupeSecondaire,
            'form' => $form->createView(),
        ]);
    }
}
