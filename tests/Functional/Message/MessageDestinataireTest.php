<?php

declare(strict_types=1);

namespace App\Tests\Functional\Message;

use App\Tests\Factory\UserFactory;
use App\Twig\DestinataireExtension;
use PHPUnit\Framework\Attributes\Group;

#[Group('functional')]
class MessageDestinataireTest extends MessagesTestCase
{
    public function testLEnvoiParValeurSigneeFonctionne(): void
    {
        $client = static::createClient();
        $auteur = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $cible = UserFactory::createOne(['username' => 'destinataire-cible']);

        $client->loginUser($auteur);
        $crawler = $client->request('GET', '/messagerie/new');
        $option = $crawler->filter('select option')->reduce(static fn ($o): bool => 'destinataire-cible' === trim($o->text()));
        static::assertCount(1, $option);
        $valeur = (string) $option->attr('value');
        static::assertSame($this->jetons()->valeurDeChoix((int) $cible->getId()), $valeur);

        $formulaire = $crawler->filter('form[name=new_message]')->form();
        $formulaire['new_message[UserRelatedByDestinataire]'] = $valeur;
        $formulaire['new_message[title]'] = 'Sujet opaque';
        $formulaire['new_message[text]'] = 'Bonjour';
        $client->submit($formulaire);

        static::assertResponseRedirects();
        static::assertSame($cible->getId(), $this->message('Sujet opaque')->getUserRelatedByDestinataire()?->getId());
    }

    public function testSeulUnJetonSigneChoisitLeDestinataire(): void
    {
        $client = static::createClient();
        UserFactory::createMany(2);
        $cible = UserFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $client->request('GET', '/messagerie/new?to=' . $cible->getId());
        static::assertSelectorNotExists('select option[selected][value="' . $this->jetons()->valeurDeChoix((int) $cible->getId()) . '"]');

        $client->request('GET', '/messagerie/new?to=' . $this->jetons()->jetonDeLien((int) $cible->getId()));
        static::assertSelectorExists('select option[selected][value="' . $this->jetons()->valeurDeChoix((int) $cible->getId()) . '"]');
    }

    private function jetons(): DestinataireExtension
    {
        $jetons = self::getContainer()->get(DestinataireExtension::class);
        static::assertInstanceOf(DestinataireExtension::class, $jetons);

        return $jetons;
    }
}
