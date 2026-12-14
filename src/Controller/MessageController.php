<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Message;
use App\Entity\User;
use App\Form\NewMessageType;
use App\Repository\UserRepository;
use App\Service\MailService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Service\Attribute\Required;

#[IsGranted('ROLE_USER')]
class MessageController extends AbstractController
{
    private MailService $mailer;

    /** Injection par mutateur : le constructeur est celui, partagé, d'AbstractController. */
    #[Required]
    public function setMailer(MailService $mailer): void
    {
        $this->mailer = $mailer;
    }

    /**
     * Affiche la messagerie de l'utilisateur.
     * Marque automatiquement tous les messages non lus comme lus à l'ouverture.
     */
    #[Route('/messagerie', name: 'messagerie')]
    public function messagerieAction(EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        foreach ($user->getMessageRelatedByDestinataires() as $message) {
            if (!$message->getLu()) {
                $message->setLu(true);
                $entityManager->persist($message);
            }
        }
        $entityManager->flush();

        return $this->render('message/messagerie.twig', [
            'user' => $user,
        ]);
    }

    /**
     * Affiche les messages archiver de l'utilisateur.
     */
    #[Route('/messagerie/archive', name: 'message.archives')]
    public function archiveAction(Request $request): Response
    {
        return $this->render('message/archive.twig', [
            'user' => $this->getUser(),
        ]);
    }

    /**
     * Affiche les messages envoyé par l'utilisateur.
     */
    #[Route('/messagerie/envoye', name: 'message.envoye')]
    public function envoyeAction(Request $request): Response
    {
        return $this->render('message/envoye.twig', [
            'user' => $this->getUser(),
        ]);
    }

    /**
     * Nouveau message.
     */
    #[Route('/messagerie/new', name: 'message.new')]
    public function newAction(
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
    ): RedirectResponse|Response {
        $message = new Message();
        $message->setUserRelatedByAuteur($this->getUser());

        $to_id = $request->query->get('to');
        if ($to_id) {
            if ($to = $userRepository->find($to_id)) {
                $message->setUserRelatedByDestinataire($to);
            } else {
                $this->addFlash('warning', 'Impossible de trouvé le destinataire');
            }
        }

        $form = $this->handleForm($message, $request, $entityManager);

        if ($form instanceof RedirectResponse) {
            return $form;
        }

        return $this->render('message/new.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Archiver un message.
     */
    #[Route('/messagerie/{message}/message-archive', name: 'message.archive')]
    public function messageArchiveAction(EntityManagerInterface $entityManager, #[MapEntity] Message $message): Response
    {
        if ($message->getUserRelatedByDestinataire() !== $this->getUser()) {
            $this->addFlash('error', 'Vous ne pouvez pas archiver ce message.');

            return $this->redirectToRoute('messagerie');
        }

        $message->setLu(true);
        $message->setArchived(true);
        $entityManager->persist($message);
        $entityManager->flush();

        $this->addFlash('success', 'Votre message a été archivé.');

        return $this->redirectToRoute('messagerie');
    }

    /**
     * Répondre à un message.
     */
    #[Route('/messagerie/{message}/response', name: 'message.response')]
    public function messageResponseAction(
        EntityManagerInterface $entityManager,
        Request $request,
        #[MapEntity]
        Message $message,
    ): RedirectResponse|Response {
        if ($message->getUserRelatedByDestinataire() !== $this->getUser()) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas répondre à ce message.');
        }

        if ($message->isSystem()) {
            $this->addFlash('error', 'Ce message est un message système, il n\'accepte pas de réponse.');

            return $this->redirectToRoute('messagerie');
        }

        $reponse = new Message();

        $reponse->setUserRelatedByAuteur($this->getUser());
        $reponse->setUserRelatedByDestinataire($message->getUserRelatedByAuteur());
        $reponse->setTitle('Réponse à "' . $message->getTitle() . '"');
        $reponse->setCreationDate(new DateTime('NOW'));
        $reponse->setUpdateDate(new DateTime('NOW'));

        $form = $this->handleForm($reponse, $request, $entityManager);

        if ($form instanceof RedirectResponse) {
            return $form;
        }

        return $this->render('message/response.twig', [
            'message' => $message,
            'user' => $this->getUser(),
            'form' => $form->createView(),
        ]);
    }

    private function addPersonnageToText(Message $message): void
    {
        if ($personnage = $this->getUser()?->getPersonnage()) {
            $message->setText(\sprintf('%s <strong>Envoyé par</strong><br />%s %s', $message->getText(), $personnage->getNom(), $personnage->getSurnom()));
        }
    }

    private function handleForm(
        Message $message,
        Request $request,
        EntityManagerInterface $entityManager,
    ): RedirectResponse|FormInterface {
        $form = $this->createForm(NewMessageType::class, $message)->add('envoyer', SubmitType::class, [
            'label' => 'Envoyer votre message',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $message = $form->getData();

            $this->addPersonnageToText($message);

            $entityManager->persist($message);
            $entityManager->flush();

            $this->mailer->notify($message);

            $this->addFlash('success', 'Votre message a été envoyé.');

            return $this->redirectToRoute('messagerie');
        }

        return $form;
    }
}
