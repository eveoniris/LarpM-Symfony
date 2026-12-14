<?php

declare(strict_types=1);

namespace App\Tests\Functional\Message;

use App\Entity\Message;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;

/** Lecture des messages enregistrés et des e-mails mis en file pendant un test. */
abstract class MessagesTestCase extends WebTestCase
{
    protected function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    protected function message(string $sujet): Message
    {
        $message = $this->entityManager()->getRepository(Message::class)->findOneBy(['title' => $sujet]);
        static::assertInstanceOf(Message::class, $message);

        return $message;
    }

    /** @return list<string> */
    protected function adressesEnFile(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        static::assertInstanceOf(InMemoryTransport::class, $transport);

        $adresses = [];
        foreach ($transport->getSent() as $enveloppe) {
            $envoi = $enveloppe->getMessage();
            static::assertInstanceOf(SendEmailMessage::class, $envoi);
            $email = $envoi->getMessage();
            static::assertInstanceOf(Email::class, $email);
            $adresses[] = $email->getTo()[0]->getAddress();
        }

        return $adresses;
    }
}
