<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\EtatCivil;
use App\Entity\Gn;
use App\Entity\LogAction;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\Restriction;
use App\Entity\StockLocalisation;
use App\Entity\User;
use App\Enum\PersonnageRoleType;
use App\Enum\LogActionType;
use App\Enum\Role;
use App\Form\EtatCivilType;
use App\Form\Personnage\PersonnageType;
use App\Form\User\UserForgotPasswordType;
use App\Form\User\UserNewPasswordType;
use App\Form\User\UserNewType;
use App\Form\User\UserPersonnageDefaultType;
use App\Form\UserRegisterType;
use App\Form\UserNotificationType;
use App\Form\UserRestrictionType;
use App\Manager\FedegnManager;
use App\Repository\InterJeuRepository;
use App\Repository\AgeRepository;
use App\Repository\AnnonceRepository;
use App\Repository\ClasseRepository;
use App\Repository\PersonnageRepository;
use App\Repository\RestrictionRepository;
use App\Repository\TerritoireRepository;
use App\Repository\UserRepository;
use App\Security\AccesMasqueException;
use App\Security\Voter\FicheCompteVoter;
use App\Service\MailService;
use App\Service\PagerService;
use App\Service\StockAcces;
use App\Service\StockResponsableService;
use App\Service\CreationPersonnageService;
use Carbon\Carbon;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use SensitiveParameter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use App\Security\IpBlocklist;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Contracts\Service\Attribute\Required;

class UserController extends AbstractController
{
    private MailService $mailer;

    /** Injection par mutateur : le constructeur est celui, partagé, d'AbstractController. */
    #[Required]
    public function setMailer(MailService $mailer): void
    {
        $this->mailer = $mailer;
    }

    private bool $isEmailConfirmationRequired = true;

    private bool $isPasswordResetEnabled = true;

    /** Mémorise le mode sombre ou clair du compte connecté (appelé par le bouton du menu). */
    #[Route('/user/theme', name: 'user.theme', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
    public function themeAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('lm_theme', $request->request->getString('_token'))) {
            return new Response('', Response::HTTP_FORBIDDEN);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return new Response('', Response::HTTP_FORBIDDEN);
        }

        $user->setUiLight('light' === $request->request->getString('mode'));
        $entityManager->flush();

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    /**
     * Liste des utilisateurs.
     * Todo voir pour lien vers Personnages, Groupes et Participation (ou sur le détail).
     */
    #[Route('/user/list', name: 'user.list')]
    #[IsGranted('ROLE_ADMIN', message: 'You are not allowed to access to this.')]
    public function adminListAction(
        Request $request,
        PagerService $pagerService,
        UserRepository $userRepository,
    ): Response {
        $pagerService->setRequest($request)->setRepository($userRepository);

        $roleFilter = $request->query->getString('role_filter');
        $validRoles = array_column(Role::cases(), 'value');
        $qb = $userRepository
            ->createQueryBuilder('user')
            ->leftJoin('user.etatCivil', 'etatCivil')
            // Les comptes de service des applications tierces ne sont pas des utilisateurs.
            ->andWhere('user.email NOT LIKE :apiEmail')
            ->setParameter('apiEmail', '%@api.larpmanager.invalid');
        if ($roleFilter && in_array(needle: $roleFilter, haystack: $validRoles, strict: true)) {
            // roles est stocké en JSON : on cible la valeur entre guillemets (ROLE_ADMIN != ROLE_SUPER_ADMIN)
            $qb->andWhere('user.roles LIKE :role')
                ->setParameter('role', '%"' . $roleFilter . '"%');
        } else {
            $roleFilter = '';
        }

        return $this->render('user/list.twig', [
            'pagerService' => $pagerService,
            'paginator' => $userRepository->searchPaginated($pagerService, $qb),
            'roles' => Role::cases(),
            'role_filter' => $roleFilter,
        ]);
    }

    #[Route('/user/emails/{role}.csv', name: 'user.emails.role')]
    #[IsGranted('ROLE_ADMIN', message: 'You are not allowed to access to this.')]
    public function emailsByRoleAction(string $role, UserRepository $userRepository): StreamedResponse
    {
        $validRoles = array_column(Role::cases(), 'value');
        if (!in_array(needle: $role, haystack: $validRoles, strict: true)) {
            throw $this->createNotFoundException('Rôle inconnu : ' . $role);
        }

        return $this->sendCsv(
            title: 'emails_role_' . strtolower(str_replace(search: 'ROLE_', replace: '', subject: $role)) . '_' . date('Ymd'),
            query: $userRepository->getEmailsByRole($role),
            header: ['Prénom', 'Nom', 'Email'],
        );
    }

    /**
     * Création d'un nouvel utilisateur.
     */
    #[Route('/user/new', name: 'user.new')]
    #[IsGranted('ROLE_ADMIN', message: 'You are not allowed to access to this.')]
    public function adminNewAction(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
    ): RedirectResponse|Response {
        $form = $this->createForm(UserNewType::class, [])->add('save', SubmitType::class, [
            'label' => "Créer l'utilisateur",
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            $user = new User();
            $user->setIsEnabled(true);
            $user->setEmail($data['email']);
            $user->setUsername($data['username']);
            $user->setRoles([User::ROLE_USER]);

            $plainPassword = $this->generatePassword();
            $hashedPassword = $passwordHasher->hashPassword($user, $plainPassword);
            $user->setPassword($hashedPassword);

            $this->entityManager->persist($user);

            if ($data['gn']) {
                $participant = new Participant();
                $participant->setUser($user);
                $participant->setGn($data['gn']);

                if ($data['billet']) {
                    $participant->setBillet($data['billet']);
                }

                $this->entityManager->persist($participant);
            }

            $this->entityManager->flush();

            // TODO // NOTIFY $app['notify']->newUser($user, $plainPassword);

            $this->addFlash('success', 'L\'utilisateur a été ajouté.');

            return $this->redirectToRoute('homepage', [], 303);
        }

        return $this->render('user/new.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Genere un mot de passe aléatoire.
     */
    protected function generatePassword(int $length = 10): string
    {
        $alphabets = range('A', 'Z');
        $numbers = range('0', '9');
        $additional_characters = ['_', '.'];

        $final_array = array_merge($alphabets, $numbers, $additional_characters);

        $password = '';

        while ($length--) {
            $key = array_rand($final_array);
            $password .= $final_array[$key];
        }

        return $password;
    }

    #[Route('/user/{user}/confirm/{token}', name: 'user.confirm-email')]
    public function confirmEmailAction(
        EntityManagerInterface $entityManager,
        #[SensitiveParameter]
        string $token,
        #[MapEntity]
        User $user,
        Security $security,
    ): RedirectResponse {
        if ($user->getConfirmationToken() !== $token) {
            $this->addFlash('alert', 'Désolé, votre lien de confirmation a expiré.');

            return $this->redirectToRoute('app_login');
        }

        $user->setConfirmationToken(null);
        $user->setEnabled(true);
        $entityManager->persist($user);
        $entityManager->flush();

        $security->login($user, 'form_login', 'main', [(new RememberMeBadge())->enable()]);

        $this->addFlash('alert', 'Merci ! Votre compte a été activé.');

        return $this->redirectToRoute('user.new-step1', ['user' => $user->getId()]);
    }

    /**
     * Renvoie l'email de confirmation à un utilisateur dont le compte n'est pas encore activé.
     *
     * Garantit la présence d'un token de confirmation valide avant l'envoi.
     *
     * @return bool false si le compte est déjà confirmé (rien à renvoyer)
     */
    private function resendConfirmation(User $user): bool
    {
        if ($user->isEnabled()) {
            return false;
        }

        if (!$user->getConfirmationToken()) {
            $user->setConfirmationToken($user->generateToken());
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        }

        $this->mailer->sendConfirmEmail($user);

        return true;
    }

    /**
     * Renvoi de l'email de confirmation depuis la fiche utilisateur (admin/orga).
     */
    #[IsGranted('ROLE_ORGA', message: 'You are not allowed to access to this.')]
    #[Route('/user/{user}/resend-confirmation', name: 'user.resend-confirmation', requirements: ['user' => Requirement::DIGITS])]
    public function resendConfirmationAction(#[MapEntity] User $user): RedirectResponse
    {
        if ($this->resendConfirmation($user)) {
            $this->addFlash('success', "L'email de confirmation a été renvoyé à " . $user->getEmail());
        } else {
            $this->addFlash('alert', 'Ce compte est déjà confirmé.');
        }

        return $this->redirectToRoute('user.detail', ['user' => $user->getId()]);
    }

    /**
     * Support (super-admin uniquement) : génère à la demande un lien de réinitialisation de
     * mot de passe et l'affiche à l'écran pour transmission manuelle à l'utilisateur (canal support).
     *
     * Régénère systématiquement le token (invalide tout lien précédent) et applique un TTL dédié
     * plus long (passwordTokenTTLSupport) que le flux public « mot de passe oublié ».
     */
    #[IsGranted('ROLE_SUPER_ADMIN', message: 'You are not allowed to access to this.')]
    #[Route('/user/{user}/support/reset-link', name: 'user.support.reset-link', requirements: ['user' => Requirement::DIGITS], methods: ['POST'])]
    public function generateSupportResetLinkAction(
        Request $request,
        #[MapEntity]
        User $user,
        ContainerBagInterface $params,
    ): RedirectResponse {
        if (!$this->isCsrfTokenValid('support-reset-link-' . (string) $user->getId(), (string) $request->request->get('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $user->setConfirmationToken($user->generateToken());
        $user->setTimePasswordResetRequested(Carbon::now()->getTimestamp());
        $user->setPasswordResetTtl((int) $params->get('passwordTokenTTLSupport'));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $url = $this->generateUrl('user.reset-password', ['token' => $user->getConfirmationToken()], UrlGeneratorInterface::ABSOLUTE_URL);

        $this->logger->info('[support-link] super-admin #{admin} a généré un lien de réinitialisation de mot de passe pour user #{user}', [
            'admin' => $this->getUser()?->getId(),
            'user' => $user->getId(),
        ]);

        $this->addFlash('support_link', $url);
        $this->addFlash('support_link_type', 'reset');

        return $this->redirectToRoute('user.detail', ['user' => $user->getId()]);
    }

    /**
     * Support (super-admin uniquement) : génère à la demande un lien de validation de compte
     * et l'affiche à l'écran pour transmission manuelle à l'utilisateur (canal support).
     *
     * Régénère systématiquement le token (invalide tout lien précédent). Sans objet si le
     * compte est déjà activé.
     */
    #[IsGranted('ROLE_SUPER_ADMIN', message: 'You are not allowed to access to this.')]
    #[Route('/user/{user}/support/confirm-link', name: 'user.support.confirm-link', requirements: ['user' => Requirement::DIGITS], methods: ['POST'])]
    public function generateSupportConfirmLinkAction(
        Request $request,
        #[MapEntity]
        User $user,
    ): RedirectResponse {
        if (!$this->isCsrfTokenValid('support-confirm-link-' . (string) $user->getId(), (string) $request->request->get('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        if ($user->isEnabled()) {
            $this->addFlash('alert', 'Ce compte est déjà activé.');

            return $this->redirectToRoute('user.detail', ['user' => $user->getId()]);
        }

        $user->setConfirmationToken($user->generateToken());
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $url = $this->generateUrl('user.confirm-email', ['user' => $user->getId(), 'token' => $user->getConfirmationToken()], UrlGeneratorInterface::ABSOLUTE_URL);

        $this->logger->info('[support-link] super-admin #{admin} a généré un lien de validation de compte pour user #{user}', [
            'admin' => $this->getUser()?->getId(),
            'user' => $user->getId(),
        ]);

        $this->addFlash('support_link', $url);
        $this->addFlash('support_link_type', 'confirm');

        return $this->redirectToRoute('user.detail', ['user' => $user->getId()]);
    }

    /**
     * Renvoi de l'email de confirmation depuis l'inscription publique.
     *
     * Réponse neutre dans tous les cas pour ne pas divulguer plus d'information
     * que la validation d'unicité de l'email.
     */
    #[Route('/user/register/resend-confirmation', name: 'user.register.resend', methods: ['POST'])]
    public function resendRegisterConfirmationAction(
        Request $request,
        IpBlocklist $ipBlocklist,
        RateLimiterFactoryInterface $registerIpLimiter,
        UserRepository $userRepository,
    ): RedirectResponse {
        $email = (string) $request->request->get('email');
        if ($ipBlocklist->isBlocked($request->getClientIp()) || !$registerIpLimiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
            $ipBlocklist->equalizeDelay();
            $email = '';
        }

        if ($email !== '') {
            $user = $userRepository->findOneBy(['email' => $email]);
            if ($user) {
                $this->resendConfirmation($user);
            }
        }

        $this->addFlash('success', "Si un compte non confirmé existe pour cette adresse, un nouvel email de confirmation vient d'être envoyé.");

        return $this->redirectToRoute('app_login');
    }

    /**
     * Edit User action.
     *
     * @throws NotFoundHttpException if no User is found with that ID
     */
    #[IsGranted('ROLE_USER', message: 'You are not allowed to access to this.')]
    #[Route('/user/{user}/edit', name: 'user.edit')]
    public function editAction(
        Request $request,
        #[MapEntity]
        ?User $user,
        UserRepository $repository,
        StockResponsableService $stockResponsables,
    ): Response {
        $errors = [];

        if (!$user) {
            throw new NotFoundHttpException('No User was found with that ID.');
        }

        $this->hasAccess($user, [Role::ORGA, Role::ADMIN]);

        $localisationsStock = null;
        if ($request->isMethod('POST')) {
            $user->setEmail((string) $request->request->getString('email'));
            $user->setEmailContact($request->request->getString('email_contact') ?: null);
            // Lié par OAuth : le pseudo vient de Discord, il n'est plus modifiable à la main.
            if (!$user->isDiscordLinked() && $request->request->has('discord_pseudo')) {
                $user->setDiscordPseudo($request->request->getString('discord_pseudo'));
            }
            if (null !== $user->getDiscordPseudo() && !preg_match('/^[a-z0-9_.]{2,32}$/i', $user->getDiscordPseudo())) {
                $errors[] = 'ID Discord invalide : 2 à 32 caractères (lettres, chiffres, "_" et ".").';
            }
            // Retour à l'ancien thème : choix personnel, ouvert à tous les comptes.
            if ($request->request->has('ui_theme_form') && $user->getId() === $this->getUser()?->getId()) {
                $user->setUiBeta('ancien' !== $request->request->getString('ui_theme'));
            }
            if ($request->request->has('username')) {
                $user->setUsername((string) $request->request->getString('username'));
            }

            $roles = $request->request->all('roles');
            if (!empty($roles) && $this->isGranted(User::ROLE_ADMIN)) {
                $roles = $this->sanitizeAssignedRoles($user, $roles);
                $user->setRoles($roles);

                $log = new LogAction();
                $log->setDate(new DateTime());
                $log->setType(LogActionType::ENTITY_UPDATE);
                $log->setUser($this->getUser());
                // Sous-droits de ROLE_STOCK_LOCALISATION : sans le rôle, aucune localisation n'est gardée.
                $localisationsStock = \in_array(StockAcces::ROLE_LOCALISATION, $roles, true) ? array_map(intval(...), array_values($request->request->all('stock_localisations'))) : [];
                $log->setData([
                    'user_id' => $user->getId(),
                    'roles' => $roles,
                    'stock_localisations' => $localisationsStock,
                ]);
                $this->entityManager->persist($log);
            }

            if ($repository->emailExists($user)) {
                $errors[] = "L'adresse e-mail existe déjà";
            }

            if ($repository->usernameExists($user)) {
                $errors[] = "Nom d'utilisateur existe déjà";
            }

            if ([] === $errors) {
                $this->entityManager->persist($user);
                $this->entityManager->flush();
                if (null !== $localisationsStock) {
                    $stockResponsables->definirLocalisations($user, $localisationsStock);
                }
                $this->addFlash('alert', 'Informations du compte enregistrées.');
            }
        }

        $availableLabels = Role::getLabels();
        $reservedRoles = [];
        if (!$this->isGranted(Role::SUPER_ADMIN->value)) {
            // Rôles réservés au super admin : non proposés à la saisie, affichés en lecture seule s'ils sont déjà attribués.
            foreach (Role::reservedToSuperAdminValues() as $reserved) {
                unset($availableLabels[$reserved]);
                if ($user->hasRole($reserved)) {
                    $reservedRoles[$reserved] = Role::from($reserved)->getLabel();
                }
            }
        }

        return $this->render('user/update.twig', [
            'error' => implode("\n", $errors),
            'user' => $user,
            'available_roles' => $availableLabels,
            'reserved_roles' => $reservedRoles,
            'stock_localisations' => $this->entityManager->getRepository(StockLocalisation::class)->findBy([], ['code' => 'ASC']),
            'stock_localisations_confiees' => StockAcces::localisationsConfiees($user),
        ]);
    }

    /**
     * Changement de mot de passe, isolé de l'édition du compte (évite le préremplissage par les gestionnaires de mots de passe).
     * Sur son propre compte le mot de passe actuel est exigé ; un ORGA/ADMIN peut le définir pour un autre compte.
     */
    #[IsGranted('ROLE_USER', message: 'You are not allowed to access to this.')]
    #[Route('/user/{user}/password', name: 'user.password', requirements: ['user' => Requirement::DIGITS])]
    public function passwordAction(
        Request $request,
        #[MapEntity]
        ?User $user,
        UserPasswordHasherInterface $passwordHasher,
    ): Response {
        if (!$user) {
            throw new NotFoundHttpException('No User was found with that ID.');
        }

        $this->hasAccess($user, [Role::ORGA, Role::ADMIN]);

        $isSelf = $user->getId() === $this->getUser()?->getId();
        $errors = [];

        if ($request->isMethod('POST')) {
            $password = $request->request->getString('password');
            $error = $this->validateNewPassword($request, $user, $passwordHasher);
            if (null !== $error) {
                $errors[] = $error;
            }

            if ([] === $errors) {
                $user->setPassword($passwordHasher->hashPassword($user, $password));
                $this->entityManager->persist($user);
                $this->entityManager->flush();
                $this->mailer->sendPasswordChanged($user, !$isSelf);
                $this->addFlash('success', 'Mot de passe modifié.');

                return $this->redirectToRoute('user.view', ['user' => $user->getId()]);
            }
        }

        return $this->render('user/password.twig', [
            'error' => implode("\n", $errors),
            'user' => $user,
            'is_self' => $isSelf,
        ]);
    }

    /**
     * Retourne le premier message d'erreur de la saisie de changement de mot de passe, ou null si elle est valide.
     */
    private function validateNewPassword(Request $request, User $user, UserPasswordHasherInterface $passwordHasher): ?string
    {
        $password = $request->request->getString('password');
        $isSelf = $user->getId() === $this->getUser()?->getId();

        if (!$this->isCsrfTokenValid('user-password-' . (string) $user->getId(), $request->request->getString('_token'))) {
            return 'Jeton de sécurité invalide, veuillez réessayer.';
        }

        if ($isSelf && !$passwordHasher->isPasswordValid($user, $request->request->getString('current_password'))) {
            return 'Le mot de passe actuel est incorrect.';
        }

        if ('' === $password) {
            return 'Le nouveau mot de passe est obligatoire.';
        }

        if ($password !== $request->request->getString('confirm_password')) {
            return 'Les mots de passe ne correspondent pas.';
        }

        return $user->validatePasswordStrength($password) ?: null;
    }

    /**
     * Un éditeur qui n'est pas super admin ne peut ni attribuer ni retirer les rôles réservés (super admin, bêta-testeur) :
     * ils sont écartés de la saisie et ceux que l'utilisateur possède déjà sont conservés.
     *
     * @param array<int, string> $roles
     *
     * @return list<string>
     */
    private function sanitizeAssignedRoles(User $user, array $roles): array
    {
        if ($this->isGranted(Role::SUPER_ADMIN->value)) {
            return array_values($roles);
        }

        $reserved = Role::reservedToSuperAdminValues();
        $kept = array_values(array_filter($roles, static fn (string $role): bool => !\in_array($role, $reserved, true)));
        foreach ($reserved as $reservedRole) {
            if ($user->hasRole($reservedRole)) {
                $kept[] = $reservedRole;
            }
        }

        return $kept;
    }

    /** @param array<int, Role> $roles */
    protected function hasAccess(User $user, array $roles = []): void
    {
        /** @var User $loggedUser */
        $loggedUser = $this->getUser();

        $this->checkHasAccess($roles, static fn () => $user->getId() === $loggedUser->getId());
    }

    /**
     * Enregistrement de l'état-civil.
     */
    #[Route('/user/etatCivil', name: 'user.etatCivil')]
    public function etatCivilAction(Request $request): RedirectResponse|Response
    {
        $etatCivil = $this->getUser()?->getEtatCivil();

        if (!$etatCivil) {
            $etatCivil = new EtatCivil();
        }

        $form = $this->createForm(EtatCivilType::class, $etatCivil)->add('save', SubmitType::class, [
            'label' => 'Sauvegarder',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $etatCivil = $form->getData();
            $this->getUser()?->setEtatCivil($etatCivil);

            $this->entityManager->persist($this->getUserOrDeny());
            $this->entityManager->persist($etatCivil);
            $this->entityManager->flush();

            $this->addFlash('success', 'Vos informations ont été enregistrées.');

            return $this->redirectToRoute('homepage', [], 303);
        }

        return $this->render('user/etatCivil.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Affiche les informations de la fédéGN.
     */
    #[Route('/user/fedegn', name: 'user.fedegn')]
    public function fedegnAction(FedegnManager $fedegnManager): Response
    {
        $etatCivil = $this->getUser()?->getEtatCivil();

        // $statutEtatCivil = $fedegnManager->test($etatCivil);
        return $this->render('user/fedegn.twig', [
            'etatCivil' => $etatCivil,
            'fedegnManager' => $fedegnManager,
        ]);
    }

    #[Route('/user/forgot', name: 'user.forgot-password')]
    public function forgotPasswordAction(
        EntityManagerInterface $entityManager,
        Request $request,
        MailerInterface $mailer,
        ContainerBagInterface $params,
        IpBlocklist $ipBlocklist,
        #[Target('forgot_password_ip.limiter')]
        RateLimiterFactoryInterface $forgotPasswordIpLimiter,
        #[Target('forgot_password_email.limiter')]
        RateLimiterFactoryInterface $forgotPasswordEmailLimiter,
        UserRepository $userRepository,
    ): RedirectResponse|Response {
        if (false !== $this->isGranted('ROLE_USER') && null !== $this->getUser()?->getId()) {
            $this->addFlash('alert', 'Vous êtes déjà connecté');

            return $this->redirectToRoute('user.view', ['user' => $this->getUser()?->getId()]);
        }

        if (!$this->isPasswordResetEnabled) {
            throw new NotFoundHttpException('Password resetting is not enabled.');
        }

        $form = $this->createForm(UserForgotPasswordType::class, [])->add('save', SubmitType::class, [
            'label' => 'Envoyer une réinitialisation de votre mot de passe',
            'attr' => [
                'class' => 'btn btn-secondary',
            ],
        ]);

        $form->handleRequest($request);

        $email = $request->request->get('email', $request->query->get('email', $request->getSession()->get('_security.last_username')));
        if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $email = '';
        }

        $error = null;
        if ($form->isSubmitted() && $form->isValid()) {
            $email = $form->getData();

            // IP bloquée ou trop de demandes (par IP, par adresse) : même réponse qu'un envoi réussi, sans rien envoyer.
            if (
                $ipBlocklist->isBlocked($request->getClientIp())
                || !$forgotPasswordIpLimiter->create((string) $request->getClientIp())->consume()->isAccepted()
                || !$forgotPasswordEmailLimiter->create(mb_strtolower(\is_array($email) ? (string) ($email['email'] ?? '') : (string) $email))->consume()->isAccepted()
            ) {
                $ipBlocklist->equalizeDelay();
                $this->addFlash('alert', 'Les instructions pour enregistrer votre mot de passe ont été envoyé par mail.');

                return $this->redirectToRoute('app_login');
            }

            $user = $userRepository->findOneBy(['email' => $email]);

            if ($user) {
                // Initialize and send the password reset request.
                $user->setTimePasswordResetRequested(Carbon::now()->getTimestamp());
                // TTL public par défaut : purge d'un éventuel TTL support (24h) laissé par un lien précédent.
                $user->setPasswordResetTtl(null);
                if (!$user->getConfirmationToken()) {
                    $user->setConfirmationToken($user->generateToken());
                }

                $entityManager->persist($user);
                $entityManager->flush();

                $url = $this->generateUrl('user.reset-password', ['token' => $user->getConfirmationToken()], UrlGeneratorInterface::ABSOLUTE_URL);

                $resetExpireAt = Carbon::createFromTimestamp($user->getTimePasswordResetRequested(), 'Europe/Paris')->addSeconds($params->get('passwordTokenTTL'))->format('Y-m-d H:i:s');
                $context = [
                    'resetUrl' => $url,
                    'resetExpireAt' => $resetExpireAt,
                    'uiBeta' => $user->isUiBeta(),
                ];
                $subject = $this->renderBlock('user/email/forgotPassword.twig', 'subject', $context);
                $textBody = $this->renderBlock('user/email/forgotPassword.twig', 'body_text', $context);
                $context['subject'] = $subject;

                $email = (new TemplatedEmail())
                    ->to($user->getEmail())
                    ->subject((string) $subject->getContent())
                    // TODo ->locale($user->getLocal())
                    ->text((string) $textBody->getContent())
                    ->htmlTemplate('user/email/forgotPassword.twig')
                    ->context($context);
                $mailer->send($email);

                $this->addFlash('alert', 'Les instructions pour enregistrer votre mot de passe ont été envoyé par mail.');
                $request->getSession()->get('_security.last_username', $email);

                return $this->redirectToRoute('app_login');
            }

            $this->addFlash('error', 'No user account was found with that email address.');
        }

        return $this->render('user/forgot-password.twig', [
            'email' => $email,
            'fromAddress' => $params->get('fromEmailAddress'),
            'error' => $error,
            'form' => $form,
        ]);
    }

    /**
     * Formulaire de participation à un jeu.
     */
    #[Route('/user/{gn}/participe', name: 'user.gn.participe')]
    public function gnParticipeAction(Request $request, Gn $gn): RedirectResponse|Response
    {
        if ($gn->isPast() || $this->getUser()?->takePart($gn)) {
            $this->addFlash('info', $gn->isPast() ? 'Le jeu est terminé, il n\'est plus possible d\'y participer.' : 'Vous participez déjà à ce jeu.');

            return $this->redirectToRoute('homepage', [], 303);
        }

        $form = $this->createFormBuilder($gn)->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && (!$gn->getBesoinValidationCi() || 'ok' === $request->request->get('acceptCi'))) {
            $participant = new Participant();
            $participant->setUser($this->getUser());
            $participant->setGn($gn);

            if ($gn->getBesoinValidationCi()) {
                $participant->setValideCiLe(new DateTime('NOW'));
            }

            $this->entityManager->persist($participant);
            $this->entityManager->flush();

            $this->addFlash('success', 'Vous participez maintenant à ' . $gn->getLabel() . ' !');

            return $this->redirectToRoute('homepage', [], 303);
        }

        return $this->render('gn/participe.twig', [
            'gn' => $gn,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Formulaire de validation des cg , si cette validation n'a pas été réalisé à la participation.
     */
    #[Route('/user/{gn}/validationci', name: 'user.gn.validationci')]
    public function gnValidCiAction(Request $request, Gn $gn): RedirectResponse|Response
    {
        if (null === $this->getUser()?->getParticipant($gn)) {
            $this->addFlash('info', 'Vous ne participez pas à ce jeu.');

            return $this->redirectToRoute('homepage', [], 303);
        }

        $form = $this->createFormBuilder()->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && 'ok' === $request->request->get('acceptCi')) {
            $participant = $this->getUser()?->getParticipant($gn);
            $participant->setValideCiLe(new DateTime('NOW'));

            $this->entityManager->persist($participant);
            $this->entityManager->flush();

            $this->addFlash('success', 'Vous avez validé les condition d\'inscription pour ' . $gn->getLabel() . ' !');

            return $this->redirectToRoute('homepage', [], 303);
        }

        return $this->render('gn/validation_ci.twig', [
            'gn' => $gn,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/user/new/step1', name: 'user.new-step1')]
    public function newUserStep1Action(AnnonceRepository $annonceRepository): Response
    {
        if ($this->getUser()?->getEtatCivil()) {
            $annonces = $annonceRepository->findBy(['archive' => false, 'gn' => null], ['update_date' => 'DESC']);

            return $this->render('homepage/index.twig', [
                'annonces' => $annonces,
                'user' => $this->getUser(),
            ]);
        }

        // Todo : in homepage/new-user/step1 or in user/new/step
        return $this->render('newUser/step1.twig', []);
    }

    /**
     * Seconde étape pour un nouvel utilisateur : enregistrer les informations administratives.
     */
    #[Route('/user/new/step2', name: 'user.new-step2')]
    #[IsGranted(Role::USER->value)]
    public function newUserStep2Action(Request $request): RedirectResponse|Response
    {
        $etatCivil = $this->getUser()?->getEtatCivil();
        if (!$etatCivil) {
            $etatCivil = new EtatCivil();
        }

        $form = $this->createForm(EtatCivilType::class, $etatCivil)->add('valider', SubmitType::class, [
            'label' => 'Étape suivante',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $etatCivil = $form->getData();
            $this->getUser()?->setEtatCivil($etatCivil);

            $this->entityManager->persist($this->getUserOrDeny());
            $this->entityManager->flush();

            return $this->redirectToRoute('user.new-step3', [], 303);
        }

        return $this->render('newUser/step2.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/user/new/step3', name: 'user.new-step3')]
    public function newUserStep3Action(Request $request, RestrictionRepository $restrictionRepository): RedirectResponse|Response
    {
        // Restrictions figées par un GN verrouillé : l'étape est sautée, elles se consultent sur la page dédiée.
        if (null !== $restrictionRepository->gnQuiFige($this->getUserOrDeny())) {
            return $this->redirectToRoute('user.new-step4', [], 303);
        }

        $form = $this->createForm(UserRestrictionType::class, $this->getUser())->add('valider', SubmitType::class, [
            'label' => 'Étape suivante',
            'attr' => ['class' => 'btn btn-secondary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->enregistrerRestrictions($form->getData());

            return $this->redirectToRoute('user.new-step4', [], 303);
        }

        return $this->render('newUser/step3.twig', [
            'form' => $form,
        ]);
    }

    /**
     * Quatrième étape pour un nouvel utilisateur : choisir un GN.
     */
    #[Route('/user/new/step4', name: 'user.new-step4')]
    public function newUserStep4Action(): Response
    {
        return $this->render('newUser/step4.twig');
    }

    /**
     * Choix du personnage actif sur LarpManager.
     *
     * Cette notion est applicative : elle détermine au nom de quel personnage le
     * joueur agit dans l'outil (signature des messages, candidature à un groupe).
     * Elle ne concerne pas le personnage principal d'une participation à un GN.
     */
    #[Route('/user/{user}/personage/default', name: 'user.personnageDefault')]
    public function personnageDefaultAction(Request $request, #[MapEntity] User $user): RedirectResponse|Response
    {
        $this->hasAccess($user, [Role::ORGA, Role::ADMIN]);

        $form = $this->createForm(UserPersonnageDefaultType::class, $user, [
            'user' => $user,
            'limit' => $this->limitePersonnagesActifs(),
        ])->add('save', SubmitType::class, ['label' => 'Sauvegarder']);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
            $this->addFlash('success', 'Votre personnage actif a été enregistré.');
        }

        return $this->render('user/personnageDefault.twig', [
            'form' => $form->createView(),
            'User' => $user,
        ]);
    }

    /**
     * Bascule rapide du personnage actif depuis le menu.
     */
    #[Route('/user/personnageActif/{personnage}', name: 'user.personnageActif.switch', methods: ['POST'])]
    #[IsGranted(Role::USER->value)]
    public function personnageActifSwitchAction(
        Request $request,
        #[MapEntity]
        Personnage $personnage,
    ): RedirectResponse {
        /** @var User $user */
        $user = $this->getUser();

        // Ces deux gardes ne modifient rien : les placer avant la vérification du
        // jeton rend le refus explicite quelle que soit la validité de celui-ci.
        if ($personnage->getUser()?->getId() !== $user->getId()) {
            throw new AccessDeniedException();
        }

        if (!$personnage->getVivant()) {
            $this->addFlash('error', 'Ce personnage est mort, il ne peut pas devenir votre personnage actif.');

            return $this->redirectToReferer($request) ?? $this->redirectToRoute('homepage', [], 303);
        }

        if (!$this->isCsrfTokenValid('personnage_actif_' . $personnage->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToReferer($request) ?? $this->redirectToRoute('homepage', [], 303);
        }

        $user->setPersonnage($personnage);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->addFlash('success', sprintf('%s est désormais votre personnage actif.', $personnage->getIdentity()));

        return $this->redirectToReferer($request) ?? $this->redirectToRoute('homepage', [], 303);
    }

    /**
     * Les scénaristes et l'organisation manipulent beaucoup de personnages : la
     * liste ne leur est pas tronquée.
     */
    private function limitePersonnagesActifs(): ?int
    {
        $sansLimite = $this->hasRoles([Role::SCENARISTE, Role::ORGA, Role::ADMIN]);

        return $sansLimite ? null : UserPersonnageDefaultType::DEFAULT_LIMIT;
    }

    #[Route('/user/{user}/personage/list', name: 'user.personnage.list')]
    public function personnagesListAction(
        #[MapEntity]
        User $user,
        Request $request,
        PagerService $pagerService,
        PersonnageRepository $personnageRepository,
        InterJeuRepository $interJeuRepository,
    ): Response {
        $this->hasAccess($user, [Role::ORGA, Role::ADMIN, Role::SCENARISTE]);
        $this->setCan(static::CAN_WRITE, true);

        $pagerService->setRequest($request)->setLimit(25)->setRepository($personnageRepository);

        $queryBuilder = $personnageRepository->user($personnageRepository->createQueryBuilder($personnageRepository->getAlias()), $user);

        // Participations depuis lesquelles le joueur peut créer (ou prendre) un
        // personnage : GN non terminé, groupe et billet, groupe non verrouillé.
        $maintenant = new DateTime();
        $participationsCreation = array_values(array_filter($user->getParticipants()->toArray(), static function (Participant $participant) use ($maintenant): bool {
            $dateFin = $participant->getGn()->getDateFin();

            return null !== $participant->getBillet() && null !== $participant->getGroupeGn() && !$participant->isVerrouille() && (null === $dateFin || $dateFin >= $maintenant);
        }));

        return $this->render('user/personnages.twig', [
            'pagerService' => $pagerService,
            'paginator' => $personnageRepository->searchPaginated($pagerService, $queryBuilder),
            'user' => $user,
            'canAdd' => $this->can(static::CAN_WRITE),
            'participationsCreation' => $participationsCreation,
            // Voie inter-jeu : proposée au seul joueur autorisé, sur sa propre liste.
            'interJeuxAutorisation' => $this->getUser() === $user && $user->hasAutorisationInterJeu() && !$user->hasParticipation() ? $interJeuRepository->findAVenir() : [],
        ]);
    }

    /**
     * Création d'un personnage assigné à un utilisateur, hors participation à un GN
     * (par exemple pour un inter-jeu).
     *
     * - Staff (orga, scénariste) : création libre, pour n'importe quel utilisateur.
     * - Joueur : pour lui-même uniquement, avec un état civil et au moins une participation
     *   dans un groupe (passée, en cours ou à venir), dans la limite de 3 personnages vivants.
     *   Sinon il voit une page d'alerte plutôt qu'un refus sec (règles : CreationPersonnageService).
     */
    #[Route('/user/{user}/personnage/add', name: 'user.personnage.add')]
    #[IsGranted(Role::USER->value)]
    public function personnagesAddAction(
        Request $request,
        #[MapEntity]
        User $user,
        CreationPersonnageService $creationPersonnage,
        AgeRepository $ageRepository,
        ClasseRepository $classeRepository,
        TerritoireRepository $territoireRepository,
    ): RedirectResponse|Response {
        $isStaff = $this->hasRoles([Role::ORGA, Role::SCENARISTE]);
        if (!$isStaff && $user->getId() !== $this->getUser()?->getId()) {
            throw $this->createAccessDeniedException();
        }

        // Décision commune : état civil, participation dans un groupe, limite de vivants (staff exempté)
        if (null !== ($motif = $creationPersonnage->refusHorsGn($user))) {
            return $this->render('personnage/creation_impossible.twig', [
                'motif' => $motif,
                'groupe' => null,
                'scenariste' => null,
                'retour' => $this->generateUrl('user.personnage.list', ['user' => $user->getId()]),
            ]);
        }

        $gn = $creationPersonnage->gnDeReference();
        $classes = $classeRepository->findAllCreation();
        $form = $this->createForm(PersonnageType::class, new Personnage(), [
            'annee_naissance' => $creationPersonnage->aideAnneeNaissance($gn),
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Personnage $personnage */
            $personnage = $form->getData();
            $annee = $form->has('anneeNaissance') ? $form->get('anneeNaissance')->getData() : null;
            $erreur = $creationPersonnage->initialiser($personnage, $user, null, PersonnageRoleType::PRINCIPAL, \is_int($annee) ? $annee : null, $gn);
            if (null === $erreur) {
                $this->entityManager->flush();

                return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], 303);
            }
            $form->addError(new FormError($erreur));
        }

        return $this->render('personnage/add.twig', [
            'form' => $form->createView(),
            'ages' => $ageRepository->findAllOnCreation(),
            'classes' => array_unique($classes),
            'territoires' => $territoireRepository->findRoot(),
            'gn' => $gn,
        ]);
    }

    #[Route('/user/register ', name: 'user.register')]
    // @mago-expect lint:excessive-parameter-list
    public function registerAction(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        Security $security,
        IpBlocklist $ipBlocklist,
        RateLimiterFactoryInterface $registerIpLimiter,
        UserRepository $userRepository,
    ): RedirectResponse|Response {
        $form = $this->createForm(UserRegisterType::class);

        $form->handleRequest($request);

        // Le mot de passe est contrôlé avant le limiteur : une saisie refusée ne compte pas comme inscription.
        if ($form->isSubmitted() && $form->isValid() && $this->isRegisterPasswordAccepted($form)) {
            // IP bloquée ou trop d'inscriptions : même écran qu'une inscription réussie, sans compte ni mail.
            if ($ipBlocklist->isBlocked($request->getClientIp()) || !$registerIpLimiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
                $ipBlocklist->equalizeDelay();

                return $this->render('user/register-confirmation-sent.twig', [
                    'email' => $form->get('email')->getData(),
                ]);
            }

            try {
                /** @var User $user */
                $user = $form->getData();

                $hashedPassword = $passwordHasher->hashPassword($user, $user->getPassword());
                $user->setPassword($hashedPassword);

                if ($this->isEmailConfirmationRequired) {
                    $user->setEnabled(false);
                    $user->setConfirmationToken($user->generateToken());
                }

                $this->entityManager->persist($user);
                $this->entityManager->flush();

                if ($this->isEmailConfirmationRequired) {
                    $this->mailer->sendConfirmEmail($user);

                    // Render the "go check your email" page.
                    return $this->render('user/register-confirmation-sent.twig', [
                        'email' => $user->getEmail(),
                    ]);
                }

                $security->login($user, 'form_login', 'main', [(new RememberMeBadge())->enable()]);
                $this->addFlash('success', 'Votre compte a été créé ! vous pouvez maintenant rejoindre un groupe et créer votre personnage');

                return $this->redirectToRoute('homepage');
            } catch (InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }

        // Si l'email saisi correspond à un compte existant non confirmé, proposer le renvoi.
        $pendingEmail = null;
        if ($form->isSubmitted()) {
            $submittedEmail = (string) $form->get('email')->getData();
            if ($submittedEmail !== '') {
                $existing = $userRepository->findOneBy(['email' => $submittedEmail]);
                if ($existing && !$existing->isEnabled()) {
                    $pendingEmail = $submittedEmail;
                }
            }
        }

        return $this->render('user/register.twig', [
            'error' => $error ?? null,
            'form' => $form,
            'name' => $request->request->get('name'),
            'email' => $request->request->get('email'),
            'username' => $request->request->get('username'),
            'pendingEmail' => $pendingEmail,
        ]);
    }

    /** Ajoute les erreurs sur le mot de passe d'inscription, et indique s'il est accepté. */
    private function isRegisterPasswordAccepted(FormInterface $form): bool
    {
        /** @var User $user */
        $user = $form->getData();
        $password = $user->getPassword();
        $accepted = true;

        if ($password !== $form->get('confirm_password')->getData()) {
            $form->get('confirm_password')->addError(new FormError("Passwords don't match."));
            $accepted = false;
        }

        if ($error = $user->validatePasswordStrength($password)) {
            $form->get('pwd')->addError(new FormError($error));
            $accepted = false;
        }

        return $accepted;
    }

    /**
     * Renvoyer un email de confirmation.
     *
     * @throws NotFoundHttpException
     */
    #[Route('/user/reset-password/{token}', name: 'user.reset-password')]
    // @mago-expect lint:excessive-parameter-list
    public function resetPasswordAction(
        UserRepository $userRepository,
        Request $request,
        #[SensitiveParameter]
        string $token,
        ContainerBagInterface $params,
        UserPasswordHasherInterface $passwordHasher,
        Security $security,
    ): Response {
        if (!$this->isPasswordResetEnabled) {
            throw new NotFoundHttpException('Password resetting is not enabled.');
        }

        $form = $this->createForm(UserNewPasswordType::class, [])->add('save', SubmitType::class, [
            'label' => 'Modifier',
            'attr' => [
                'class' => 'btn btn-secondary',
            ],
        ]);

        $form->handleRequest($request);

        $user = $userRepository->findOneByConfirmationToken($token);

        // TTL dédié si le lien a été généré par le support (super-admin), sinon TTL public par défaut.
        $effectiveTtl = $user?->getPasswordResetTtl() ?? (int) $params->get('passwordTokenTTL');

        if (!$user || $user->isPasswordResetRequestExpired($effectiveTtl)) {
            $this->addFlash('alert', 'Sorry, your password reset link has expired.');

            // throw new GoneHttpException('This action is expired');

            return $this->redirectToRoute('app_login');
        }

        $error = '';
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            // Validate the password
            $password = $data['password'];
            if ($password !== $data['confirm_password']) {
                $error = "Passwords don't match.";
            }

            $error = $error ?: $user->validatePasswordStrength($password);

            if (!$error) {
                // Set the password and log in.
                $hashedPassword = $passwordHasher->hashPassword($user, $password);

                // First set : importing from VA
                $roles = $user->getRoles();
                if (empty($user->getPwd())) {
                    // Get role from V1
                    $rights = explode(',', $user->getRights());
                    foreach ($rights as $right) {
                        if (empty($right)) {
                            continue;
                        }

                        if (Role::tryFrom($right)) {
                            $roles[] = $right;
                        }
                    }
                }
                $user->setRoles($roles);

                $user->setPassword($hashedPassword);
                $user->setConfirmationToken(null);
                $user->setPasswordResetTtl(null);
                $user->setEnabled(true);

                $this->entityManager->persist($user);
                $this->entityManager->flush();
                // Premier mot de passe compris : le lien a pu être utilisé par un tiers.
                $this->mailer->sendPasswordChanged($user);
                $security->login($user, 'form_login', 'main', [(new RememberMeBadge())->enable()]);
                $this->addFlash('alert', 'Your password has been reset and you are now signed in.');

                return $this->redirectToRoute('user.view', ['user' => $user->getId()]);
            }
        }

        return $this->render('user/reset-password.twig', [
            'user' => $user,
            'token' => $token,
            'error' => $error,
            'form' => $form,
        ]);
    }

    /**
     * Enregistre les restrictions choisies et la date de confirmation ; rappelle le mail à envoyer pour « Autre ».
     */
    private function enregistrerRestrictions(User $user): void
    {
        $user->setRestrictionsSaisiesLe(new DateTime());
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $autre = $user->getRestrictions()->exists(static fn (int|string $cle, Restriction $restriction): bool => $restriction->isAutre());
        if ($autre) {
            $this->addFlash('alert', 'Vous avez coché « Autre » : envoyez un mail à ' . Restriction::MAIL_GESTION . ' pour préciser la nature de votre allergie ou restriction.');
        }
    }

    /**
     * Choix des restrictions alimentaires par l'utilisateur.
     */
    #[Route('/user/restriction', name: 'user.restriction')]
    public function restrictionAction(Request $request, RestrictionRepository $restrictionRepository): RedirectResponse|Response
    {
        // Après le verrouillage d'un GN où l'utilisateur est inscrit, les restrictions sont figées jusqu'à la fin du jeu :
        // formulaire désactivé, donc toute soumission est ignorée.
        $gnQuiFige = $restrictionRepository->gnQuiFige($this->getUserOrDeny());
        $form = $this->createForm(UserRestrictionType::class, $this->getUser(), ['disabled' => null !== $gnQuiFige]);
        if (null === $gnQuiFige) {
            $form->add('save', SubmitType::class, ['label' => 'Sauvegarder']);
        }

        $form->handleRequest($request);

        if (null === $gnQuiFige && $form->isSubmitted() && $form->isValid()) {
            $this->enregistrerRestrictions($form->getData());

            $this->addFlash('success', 'Vos informations ont été enregistrées.');

            return $this->redirectToRoute('homepage', [], 303);
        }

        return $this->render('user/restriction.twig', [
            'form' => $form,
            'gnQuiFige' => $gnQuiFige,
        ]);
    }

    /**
     * Préférences de notification : l'utilisateur ne règle que son propre compte.
     */
    #[Route('/user/notifications', name: 'user.notifications', methods: ['GET', 'POST'])]
    #[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
    public function notificationsAction(Request $request): RedirectResponse|Response
    {
        $form = $this->createForm(UserNotificationType::class, $this->getUserOrDeny());
        $form->add('save', SubmitType::class, ['label' => 'Sauvegarder']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'Vos préférences ont été enregistrées.');

            return $this->redirectToRoute('user.notifications', [], 303);
        }

        return $this->render('user/notifications.twig', ['form' => $form]);
    }

    /**
     * View User action.
     *
     * @throws NotFoundHttpException if no User is found with that ID
     */
    #[Route('/user/{user}', name: 'user.view', requirements: ['user' => Requirement::DIGITS])]
    #[Route('/user/{user}', name: 'user.detail', requirements: ['user' => Requirement::DIGITS])]
    public function viewAction(#[MapEntity] User $user, Request $request): Response
    {
        if (!$this->isGranted(FicheCompteVoter::VOIR, $user)) {
            throw new AccesMasqueException('Fiche compte non accessible.');
        }

        if (!$user->isEnabled() && !$this->isGranted('ROLE_ADMIN')) {
            throw new NotFoundHttpException('That User is disabled (pending email confirmation).');
        }

        $this->setCan(self::CAN_READ_SECRET, $this->isGranted(Role::SCENARISTE->value));
        $this->setCan(self::CAN_MANAGE, $this->hasRoles([Role::ADMIN, Role::ORGA]) || $user->getId() === $this->getUser()?->getId());

        return $this->render('user/detail.twig', [
            'user' => $user,
            'vueContact' => !$this->isGranted(FicheCompteVoter::COMPLETE, $user),
            'diagnosticIp' => $this->isGranted('ROLE_SUPER_ADMIN') ? $this->buildIpDiagnostic($request) : null,
        ]);
    }

    /**
     * Diagnostic de la résolution de l'IP client (réservé aux super admins).
     * Décrit la requête courante de la personne qui consulte la page.
     *
     * @return array<string, mixed>
     */
    private function buildIpDiagnostic(Request $request): array
    {
        $remoteAddr = $request->server->get('REMOTE_ADDR');
        $trustedProxies = Request::getTrustedProxies();

        return [
            'clientIp' => $request->getClientIp(),
            'remoteAddr' => $remoteAddr,
            'forwardedFor' => $request->headers->get('X-Forwarded-For'),
            'forwardedProto' => $request->headers->get('X-Forwarded-Proto'),
            'forwardedHost' => $request->headers->get('X-Forwarded-Host'),
            'trustedProxies' => $trustedProxies,
            'remoteAddrTrusted' => null !== $remoteAddr && [] !== $trustedProxies && IpUtils::checkIp($remoteAddr, $trustedProxies),
            'envValue' => $_SERVER['SYMFONY_TRUSTED_PROXIES'] ?? $_ENV['SYMFONY_TRUSTED_PROXIES'] ?? '',
            'userAgent' => $request->headers->get('User-Agent'),
        ];
    }

    /**
     * Affiche le détail de l'utilisateur courant.
     */
    #[Route('/self', name: 'user.self')]
    #[IsGranted('ROLE_USER', message: 'You are not allowed to access to this.')]
    public function viewSelfAction(): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->forward('App\Controller\UserController::viewAction', [
            'id' => $user->getId(),
        ]);
    }
}
