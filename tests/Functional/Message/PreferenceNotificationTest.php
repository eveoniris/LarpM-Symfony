<?php

declare(strict_types=1);

namespace App\Tests\Functional\Message;

use App\Entity\User;
use App\Service\MailService;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bridge\Twig\Mime\BodyRenderer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/** Préférence « Non » / « Par e-mail » des notifications de nouveau message. */
#[Group('functional')]
class PreferenceNotificationTest extends MessagesTestCase
{
    public function testParDefautLEmailPartAvecLeLienDeReglage(): void
    {
        static::createClient();
        $joueur = UserFactory::createOne(['email' => 'oui@example.test']);
        $this->mailService()->newSystemMessage($joueur, 'Détail', 'Avec e-mail');

        static::assertSame(['oui@example.test'], $this->adressesEnFile());
        static::assertStringContainsString('/user/notifications', $this->texteDuDernierEmail());
    }

    public function testPreferenceDesactiveeLeMessageResteSansEmail(): void
    {
        static::createClient();
        $joueur = UserFactory::createOne(['notificationEmail' => false]);
        $auteur = UserFactory::createOne();

        $this->mailService()->newMessage($joueur, 'Détail', 'D’un joueur', $auteur);
        $this->mailService()->newSystemMessage($joueur, 'Détail', 'Du système');
        $this->mailService()->notify($this->message('Du système'));

        static::assertSame([], $this->adressesEnFile());
        static::assertSame('Détail', $this->message('D’un joueur')->getText());
    }

    public function testMessageImportantEnvoyeMalgreLaPreferenceSansLienDeReglage(): void
    {
        static::createClient();
        $joueur = UserFactory::createOne(['notificationEmail' => false]);
        $this->mailService()->newImportantMessage($joueur, 'Détail', 'Important', 'force@example.test');

        static::assertSame(['force@example.test'], $this->adressesEnFile());
        static::assertStringNotContainsString('/user/notifications', $this->texteDuDernierEmail());
    }

    public function testEnvoiEnMasseAvecEtSansNotification(): void
    {
        $client = static::createClient();
        $oui = UserFactory::createOne(['email' => 'masse-oui@example.test']);
        $non = UserFactory::createOne(['email' => 'masse-non@example.test', 'notificationEmail' => false]);
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_ADMIN']]));
        $ids = $oui->getId() . ',' . $non->getId();

        $this->envoyerEnMasse($client, $ids, 'Masse silencieuse', notifier: false);
        static::assertSame([], $this->adressesEnFile());

        $this->envoyerEnMasse($client, $ids, 'Masse notifiée', notifier: true);
        static::assertSame(['masse-oui@example.test'], $this->adressesEnFile());
    }

    public function testPageRefuseeAUnAnonyme(): void
    {
        $client = static::createClient();
        $client->request('GET', '/user/notifications');

        static::assertResponseRedirects();
    }

    public function testLeJoueurEnregistreSonChoix(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $client->loginUser($joueur);

        $crawler = $client->request('GET', '/user/notifications');
        static::assertResponseIsSuccessful();

        $formulaire = $crawler->selectButton('Sauvegarder')->form();
        $formulaire['user_notification[notificationEmail]'] = '0';
        $client->submit($formulaire);

        static::assertResponseRedirects('/user/notifications');
        static::assertFalse($this->preference($joueur));
    }

    public function testEnvoiSansChoixOuSansJetonNeChangeRien(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $client->loginUser($joueur);

        $crawler = $client->request('GET', '/user/notifications');
        $jeton = $crawler->filter('input[name="user_notification[_token]"]')->attr('value');

        $client->request('POST', '/user/notifications', ['user_notification' => ['_token' => $jeton, 'save' => '']]);
        static::assertResponseStatusCodeSame(422);
        static::assertTrue($this->preference($joueur));

        $client->request('POST', '/user/notifications', [
            'user_notification' => ['notificationEmail' => '0', '_token' => 'faux', 'save' => ''],
        ]);
        static::assertTrue($this->preference($joueur));
    }

    private function envoyerEnMasse(KernelBrowser $client, string $ids, string $titre, bool $notifier): void
    {
        $crawler = $client->request('GET', '/admin/messages-masse');
        $client->request('POST', '/admin/messages-masse', [
            'type' => 'user',
            'ids' => $ids,
            'titre' => $titre,
            'texte' => '<p>Salut</p>',
            'auteur' => 'systeme',
            '_token' => $crawler->filter('input[name=_token]')->attr('value'),
            'action' => 'envoyer',
        ] + ($notifier ? ['notify' => '1'] : []));
        static::assertResponseRedirects('/admin/messages-masse');
    }

    private function preference(User $joueur): bool
    {
        $relu = $this->entityManager()->find(User::class, $joueur->getId());
        static::assertInstanceOf(User::class, $relu);
        $this->entityManager()->refresh($relu);

        return $relu->isNotificationEmail();
    }

    private function texteDuDernierEmail(): string
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        static::assertInstanceOf(InMemoryTransport::class, $transport);
        $envois = $transport->getSent();
        $envoi = end($envois) ? end($envois)->getMessage() : null;
        static::assertInstanceOf(SendEmailMessage::class, $envoi);
        $email = $envoi->getMessage();
        static::assertInstanceOf(TemplatedEmail::class, $email);

        /** @var \Twig\Environment $twig */
        $twig = self::getContainer()->get('twig');
        (new BodyRenderer($twig))->render($email);

        return (string) $email->getTextBody();
    }

    private function mailService(): MailService
    {
        return self::getContainer()->get(MailService::class);
    }
}
