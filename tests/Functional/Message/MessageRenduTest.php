<?php

declare(strict_types=1);

namespace App\Tests\Functional\Message;

use App\Entity\Message;
use App\Entity\User;
use App\Service\MailService;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\BodyRendererInterface;
use Twig\Environment;

/** Rendu HTML du texte des messages : mise en forme conservée, contenu actif retiré. */
#[Group('functional')]
class MessageRenduTest extends MessagesTestCase
{
    /** @return iterable<string, array{string}> */
    public static function contenusRetires(): iterable
    {
        yield 'gestionnaire d\'événement' => ['<img src="x" onerror="alert(1)">'];
        yield 'script' => ['<p>a</p><script>alert(1)</script>'];
        yield 'svg' => ['<svg onload="alert(1)"></svg>'];
        yield 'lien javascript en markdown' => ['[a](javascript:alert(1))'];
        yield 'lien javascript en HTML' => ['<a href="javascript:alert(1)">a</a>'];
        yield 'lien javascript encodé' => ['<a href="&#106;ava&#x09;script:alert(1)">a</a>'];
        yield 'iframe' => ['<iframe srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;"></iframe>'];
        yield 'formulaire' => ['<form action="/x"><input name="a"><button>Envoyer</button></form>'];
        yield 'position' => ['<div style="position:fixed;top:0;left:0">a</div>'];
        yield 'ressource en CSS' => ['<div style="background-color:url(https://example.com/a.png)">a</div>'];
        yield 'classe' => ['<a class="position-fixed w-100 h-100" id="navbar" href="/x">a</a>'];
    }

    #[DataProvider('contenusRetires')]
    public function testContenuRetire(string $texte): void
    {
        self::bootKernel();
        $rendu = $this->rendre($texte);

        $interdits = 'script, svg, iframe, form, input, button, [onerror], [onload], [srcdoc], [class], [id]';
        static::assertCount(0, $rendu->filter($interdits), $rendu->html(''));
        foreach ($rendu->filter('a[href]')->extract(['href']) as $href) {
            static::assertStringNotContainsStringIgnoringCase('script:', (string) $href);
        }
        foreach ($rendu->filter('[style]')->extract(['style']) as $style) {
            static::assertDoesNotMatchRegularExpression('/position|url\(/i', (string) $style);
        }
    }

    public function testMiseEnFormeConservee(): void
    {
        self::bootKernel();
        $html =
            '<h2>Titre</h2>'
            . '<p style="text-align: center;"><strong>Gras</strong></p>'
            . '<p><span style="background-color: rgb(241, 196, 15);">Surligné</span></p>'
            . '<ul><li>Puce</li></ul>'
            . '<table style="border-collapse: collapse; width: 100%;"><tbody><tr><td>Case</td></tr></tbody></table>'
            . '<p><font color="red">Ancienne police</font></p><center>Centré</center>'
            . '<p><a href="https://example.com/a">web</a> <a href="../gn/1">relatif</a></p>'
            . '<p><img src="https://example.com/a.png" alt="image"></p>'
            . '<p>'
            . str_repeat('mot ', 6000)
            . 'dernier-mot</p>';

        $rendu = $this->rendre($html);

        static::assertSame('Titre', $rendu->filter('h2')->text());
        static::assertSame('Gras', $rendu->filter('p strong')->text());
        static::assertStringContainsString('text-align: center', (string) $rendu->filter('p[style]')->attr('style'));
        static::assertStringContainsString('background-color: rgb(241, 196, 15)', (string) $rendu->filter('span')->attr('style'));
        static::assertSame('Puce', $rendu->filter('ul li')->text());
        static::assertStringContainsString('width: 100%', (string) $rendu->filter('table')->attr('style'));
        static::assertSame('Case', $rendu->filter('table td')->text());
        static::assertSame(['https://example.com/a', '../gn/1'], $rendu->filter('a')->extract(['href']));
        static::assertSame('https://example.com/a.png', $rendu->filter('img')->attr('src'));
        foreach (['Ancienne police', 'Centré', 'dernier-mot'] as $texte) {
            static::assertStringContainsString($texte, $rendu->text());
        }
    }

    public function testPagesDeMessagerieEtCourriel(): void
    {
        $client = static::createClient();
        $auteur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $destinataire = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $texte = '<p><strong>Bonjour</strong><img class="piege" src="x" onerror="alert(1)"></p>';

        $recu = $this->enregistrer($auteur, $destinataire, $texte);
        $archive = $this->enregistrer($auteur, $destinataire, $texte);
        $archive->setArchived(true);
        $this->entityManager()->flush();
        // Les collections des comptes créés ci-dessus sont vides en mémoire : la page doit les relire.
        $this->entityManager()->clear();

        $pages = [
            [$destinataire, '/messagerie'],
            [$destinataire, '/messagerie/archive'],
            [$destinataire, '/messagerie/' . $recu->getId() . '/response'],
            [$auteur, '/messagerie/envoye'],
        ];
        foreach ($pages as [$lecteur, $url]) {
            $client->loginUser($lecteur);
            $crawler = $client->request('GET', $url);
            static::assertResponseIsSuccessful($url);
            static::assertGreaterThan(0, $crawler->filter('img[src="x"]')->count(), $url);
            static::assertCount(0, $crawler->filter('[onerror], img.piege'), $url);
        }

        $mail = self::getContainer()->get(MailService::class);
        $mail->notify($this->message($recu->getTitle()), 'lecteur@example.com');

        $corps = new Crawler($this->corpsHtmlDuCourriel());
        static::assertGreaterThan(0, $corps->filter('img[src="x"]')->count());
        static::assertCount(0, $corps->filter('[onerror], img.piege'));
    }

    private function rendre(string $texte): Crawler
    {
        /** @var Environment $twig */
        $twig = self::getContainer()->get('twig');
        $html = $twig
            ->createTemplate('<div data-rendu>{{ texte|markdown_to_html|sanitize_html(\'app.message_sanitizer\') }}</div>')
            ->render(['texte' => $texte]);

        return (new Crawler($html))->filter('[data-rendu]');
    }

    private function enregistrer(User $auteur, User $destinataire, string $texte): Message
    {
        $message = new Message();
        $message->setTitle('Rendu ' . uniqid());
        $message->setText($texte);
        $message->setUserRelatedByAuteur($auteur);
        $message->setUserRelatedByDestinataire($destinataire);
        $message->setUpdateDate(new \DateTime());
        $this->entityManager()->persist($message);
        $this->entityManager()->flush();

        return $message;
    }

    private function corpsHtmlDuCourriel(): string
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        static::assertInstanceOf(InMemoryTransport::class, $transport);
        $envoi = $transport->getSent()[0]->getMessage();
        static::assertInstanceOf(SendEmailMessage::class, $envoi);
        $courriel = $envoi->getMessage();
        static::assertInstanceOf(TemplatedEmail::class, $courriel);

        /** @var BodyRendererInterface $renderer */
        $renderer = self::getContainer()->get('twig.mime_body_renderer');
        $renderer->render($courriel);

        return (string) $courriel->getHtmlBody();
    }
}
