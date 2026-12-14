<?php

declare(strict_types=1);

namespace App\Tests\Functional\Message;

use App\Entity\Message;
use App\Service\MailService;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;

#[Group('functional')]
class MessageImportantTest extends MessagesTestCase
{
    public function testBandeauJusquaSaFermeture(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $this->mailService()->newImportantMessage($joueur, 'Détail', 'À lire absolument', null);

        $client->loginUser($joueur);
        $crawler = $client->request('GET', '/messagerie/archive');
        static::assertSelectorTextContains('.alert-warning', 'À lire absolument');

        $client->submit($crawler->filter('.alert-warning form')->form());
        $client->followRedirect();
        static::assertSelectorNotExists('.alert-warning form');

        static::assertTrue($this->message('À lire absolument')->getLu());
    }

    public function testUnAutreJoueurNePeutPasFermer(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $this->mailService()->newImportantMessage($joueur, 'Détail', 'Pour un seul', null);
        $message = $this->message('Pour un seul');

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $client->request('POST', '/messagerie/' . $message->getId() . '/lu');

        static::assertResponseRedirects();
        $relu = $this->entityManager()->find(Message::class, $message->getId());
        static::assertFalse($relu?->getLu());
    }

    public function testLaNotificationPrivilegieLAdresseDeContact(): void
    {
        static::createClient();
        $joueur = UserFactory::createOne(['email' => 'compte@test.com', 'emailContact' => 'contact@test.com']);
        $this->mailService()->newSystemMessage($joueur, 'Détail', 'Information');

        static::assertSame(['contact@test.com'], $this->adressesEnFile());
    }

    private function mailService(): MailService
    {
        $mailService = self::getContainer()->get(MailService::class);
        static::assertInstanceOf(MailService::class, $mailService);

        return $mailService;
    }
}
