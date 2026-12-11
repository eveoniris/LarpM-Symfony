<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    public function __construct(
        #[Target('forgot_password_email.limiter')]
        private readonly RateLimiterFactoryInterface $forgotPasswordEmailLimiter,
    ) {
    }

    #[Route(path: '/access_denied', name: 'access_denied')]
    public function denied(): Response
    {
        return $this->render('security/denied.html.twig');
    }

    #[Route(path: '/login', name: 'app_login')]
    public function login(
        AuthenticationUtils $authenticationUtils,
        EntityManagerInterface $entityManager,
        ContainerBagInterface $params,
        MailerInterface $mailer,
        UserRepository $userRepository,
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('homepage');
        }

        // Handle password renew
        if ($user = $userRepository->findOneBy(['email' => $authenticationUtils->getLastUsername(), 'pwd' => null])) {
            // Même limite que « mot de passe oublié » : l'affichage répété de /login n'envoie pas un mail à chaque fois.
            if ($this->forgotPasswordEmailLimiter->create(mb_strtolower($user->getEmail()))->consume()->isAccepted()) {
                $this->sendRenewMail($user, $entityManager, $mailer, $params, $userRepository);
            }
            $error['messageKey'] = "Migration de compte: Vous devez renouveler votre mot de passe. les instructions pour réinitialiser votre mot de passe vous ont été envoyés.<br />
                          Si vous ne recevez pas de mail d'ici quelques minutes, vérifiez votre dossier spam ou poubelle.<br />
		                  L'expéditeur est " . $params->get('fromEmailAddress');
            $error['messageData'] = [];

            return $this->render('security/login.html.twig', [
                'last_username' => $user->getUsername(),
                'error' => $error,
            ]);
        }

        // get the login error if there is one
        $error = $authenticationUtils->getLastAuthenticationError();

        // last username entered by the user
        $lastUsername = $authenticationUtils->getLastUsername();

        return $this->render('security/login.html.twig', ['last_username' => $lastUsername, 'error' => $error]);
    }

    protected function sendRenewMail(
        User $user,
        EntityManagerInterface $entityManager,
        MailerInterface $mailer,
        ContainerBagInterface $params,
        UserRepository $userRepository,
    ): void {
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
        $subject = $this->renderBlock('user/email/renewPassword.twig', 'subject', $context);
        $textBody = $this->renderBlock('user/email/renewPassword.twig', 'body_text', $context);
        $context['subject'] = $subject;

        $email = (new TemplatedEmail())
            ->to($user->getEmail())
            ->subject((string) $subject->getContent())
            // TODo ->locale($user->getLocal())
            ->text((string) $textBody->getContent())
            ->htmlTemplate('user/email/renewPassword.twig')
            ->context($context);
        $mailer->send($email);
    }

    #[Route(path: '/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}
