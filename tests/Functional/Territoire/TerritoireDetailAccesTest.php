<?php

declare(strict_types=1);

namespace App\Tests\Functional\Territoire;

use App\Entity\Culture;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Le détail d'un territoire (lien de la carte) doit s'afficher pour tout joueur connecté,
 * y compris quand aucun groupe n'est rattaché au territoire.
 */
#[Group('functional')]
class TerritoireDetailAccesTest extends WebTestCase
{
    public function testJoueurVoitLeDetailDUnTerritoireSansGroupe(): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $client->request('GET', '/territoire/' . $territoire->getId());

        static::assertResponseIsSuccessful();
    }

    public function testJoueurVoitLeDetailDUneRegionSansGroupe(): void
    {
        $client = static::createClient();
        $region = TerritoireFactory::createOne(['territoire' => TerritoireFactory::createOne()]);
        TerritoireFactory::createOne(['territoire' => $region]);
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $client->request('GET', '/territoire/' . $region->getId());

        static::assertResponseIsSuccessful();
    }

    public function testJoueurNeVoitAucunLienDEdition(): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $crawler = $client->request('GET', '/territoire/' . $territoire->getId());

        static::assertResponseIsSuccessful();
        // Tout lien ou formulaire sous /territoire/{id}/ mène à une écriture
        $prefixe = \sprintf('/territoire/%d/', $territoire->getId());
        static::assertCount(0, $crawler->filter(\sprintf('a[href*="%1$s"], form[action*="%1$s"]', $prefixe)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pagesDEcriture(): iterable
    {
        yield 'ajout' => ['GET', '/territoire/add'];
        $pages = [
            'update',
            'update/strategie',
            'delete',
            'constructionAdd',
            'sanctuaireReligionEdit',
            'eventAdd',
            'eventUpdate',
            'updateBlason',
            'updateBonus',
            'updateCibles',
            'updateCulture',
            'updateLangues',
            'updateIngredients',
            'updateLoi',
            'updateStatut',
            'frontaliers-culturels',
        ];
        foreach ($pages as $page) {
            yield $page => ['GET', '/territoire/{id}/' . $page];
        }
        yield 'compute-voisins-geo' => ['POST', '/territoire/{id}/compute-voisins-geo'];
    }

    #[DataProvider('pagesDEcriture')]
    public function testJoueurNAccedePasAuxPagesDEcriture(string $methode, string $url): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $client->request($methode, str_replace('{id}', (string) $territoire->getId(), $url));

        static::assertResponseRedirects('/access_denied');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function lecteursDeLaDescriptionSecrete(): iterable
    {
        yield 'joueur' => ['ROLE_USER', false];
        yield 'orga' => ['ROLE_ORGA', true];
        yield 'cohérence' => ['ROLE_COHERENCE', true];
        yield 'cartographe' => ['ROLE_CARTOGRAPHE', true];
        yield 'scénariste' => ['ROLE_SCENARISTE', true];
    }

    #[DataProvider('lecteursDeLaDescriptionSecrete')]
    public function testDescriptionSecreteDeLaCultureMasqueeAuxJoueurs(string $role, bool $visible): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $culture = (new Culture())
            ->setLabel('Culture de test')
            ->setDescription('Texte public de la culture')
            ->setDescriptionComplete('Texte secret de la culture');
        $entityManager->persist($culture);
        $entityManager->flush();
        $territoire = TerritoireFactory::createOne(['culture' => $culture]);
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));

        $client->request('GET', '/territoire/' . $territoire->getId());

        static::assertResponseIsSuccessful();
        $contenu = (string) $client->getResponse()->getContent();
        static::assertStringContainsString('Texte public de la culture', $contenu);
        static::assertSame($visible, str_contains($contenu, 'Texte secret de la culture'));
        static::assertSame($visible, str_contains($contenu, 'Description secrète'));
    }

    public function testVisiteurDeconnecteVoitUnMessageLisible(): void
    {
        $client = static::createClient();
        $territoire = TerritoireFactory::createOne();

        $client->request('GET', '/territoire/' . $territoire->getId());
        $crawler = $client->followRedirect();

        // Le message passe par le filtre Markdown : mal indenté, il s'affichait comme du code
        $message = $crawler->filter('[data-role="err"] .card-text');
        static::assertCount(1, $message->filter('div.text-danger'));
        static::assertCount(1, $message->filter('button'));
        static::assertCount(0, $message->filter('pre, code'));
    }

    public function testJoueurRefuseVoitUnMessageLisible(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $crawler = $client->request('GET', '/access_denied');

        $message = $crawler->filter('[data-role="err"] .card-text');
        static::assertCount(1, $message->filter('img'));
        static::assertCount(0, $message->filter('pre, code'));
    }
}
