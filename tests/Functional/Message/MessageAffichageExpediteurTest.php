<?php

declare(strict_types=1);

namespace App\Tests\Functional\Message;

use App\Tests\Support\NonNull;
use App\Enum\AffichageExpediteur;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;

#[Group('functional')]
class MessageAffichageExpediteurTest extends MessagesTestCase
{
    use NonNull;

    /** @return iterable<string, array{AffichageExpediteur, string}> */
    public static function choix(): iterable
    {
        yield 'nom' => [AffichageExpediteur::NOM, 'Aldric'];
        yield 'surnom' => [AffichageExpediteur::SURNOM, 'Le Rouge <b>'];
        yield 'les deux' => [AffichageExpediteur::LES_DEUX, 'Aldric (Le Rouge <b>)'];
    }

    #[DataProvider('choix')]
    public function testEnvoiEtAffichageSelonLeChoix(AffichageExpediteur $choix, string $attendu): void
    {
        $client = static::createClient();
        $auteur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $cible = UserFactory::createOne(['username' => 'destinataire-cible']);
        $personnage = PersonnageFactory::createOne(['nom' => 'Aldric', 'surnom' => 'Le Rouge <b>', 'user' => $auteur]);
        $auteur->setPersonnage($personnage);
        $this->entityManager()->persist($auteur);
        $this->entityManager()->flush();

        $client->loginUser($auteur);
        $crawler = $client->request('GET', '/messagerie/new');
        $option = $crawler->filter('select option')->reduce(static fn ($o): bool => 'destinataire-cible' === trim($o->text()));
        $form = $crawler->filter('form[name=new_message]')->form();
        $form['new_message[title]'] = 'Sujet ' . $choix->value;
        $form['new_message[text]'] = 'Bonjour';
        $form['new_message[UserRelatedByDestinataire]'] = (string) $option->attr('value');
        $champ = $form['new_message[affichageExpediteur]'];
        static::assertInstanceOf(ChoiceFormField::class, $champ);
        $champ->select($choix->value);
        $client->submit($form);
        static::assertResponseRedirects('/messagerie');
        static::assertCount(1, $this->adressesEnFile(), 'Un e-mail de notification est en file.');
        $courriel = $this->courrielEnFile();
        static::assertStringContainsString('De ' . $attendu, (string) $courriel->getTextBody());
        static::assertStringContainsString(htmlspecialchars($attendu, \ENT_QUOTES), (string) $courriel->getHtmlBody());
        static::assertStringNotContainsString('Le Rouge <b>', (string) $courriel->getHtmlBody());

        $message = $this->message('Sujet ' . $choix->value);
        static::assertSame($choix, $message->getAffichageExpediteur());
        static::assertSame($attendu, $message->getAuteurLabel());
        static::assertSame('Bonjour', $message->getText(), 'Le texte ne reçoit plus de signature.');

        // Le gabarit échappe le nom du personnage.
        $this->entityManager()->clear();
        $client->loginUser(self::nonNull($message->getUserRelatedByDestinataire()));
        $client->request('GET', '/messagerie');
        static::assertResponseIsSuccessful();
        static::assertStringNotContainsString('Le Rouge <b>', (string) $client->getResponse()->getContent());
        static::assertStringContainsString(htmlspecialchars($attendu, \ENT_QUOTES), (string) $client->getResponse()->getContent());
    }

    private function courrielEnFile(): Email
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        static::assertInstanceOf(InMemoryTransport::class, $transport);
        $envoi = $transport->getSent()[0]->getMessage();
        static::assertInstanceOf(SendEmailMessage::class, $envoi);
        $email = $envoi->getMessage();
        static::assertInstanceOf(Email::class, $email);

        // Le gabarit n'est rendu qu'à l'envoi : on le rend ici pour lire les corps texte et HTML.
        if ($email instanceof TemplatedEmail && null === $email->getHtmlBody()) {
            $renderer = self::getContainer()->get('twig.mime_body_renderer');
            $renderer->render($email);
        }

        return $email;
    }
}
