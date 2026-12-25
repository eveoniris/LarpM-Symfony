<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Entity\User;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('functional')]
class ThemeTest extends WebTestCase
{
    public function testModeClairMemoriseSansPerdreLaBeta(): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne(['roles' => ['ROLE_USER'], 'uiTheme' => 'beta']);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/');
        $button = $crawler->filter('#btnSwitch');
        static::assertCount(1, $button);
        static::assertSame('dark', $crawler->filter('html')->attr('data-bs-theme'));

        $client->request('POST', (string) $button->attr('data-theme-url'), ['mode' => 'light', '_token' => $button->attr('data-theme-token')]);
        static::assertResponseStatusCodeSame(204);

        $fresh = static::getContainer()->get('doctrine')->getManager()->find(User::class, $user->getId());
        static::assertNotNull($fresh);
        static::assertTrue($fresh->isUiLight());
        static::assertTrue($fresh->isUiBeta());
        static::assertSame('light', $fresh->getUiTheme());

        $crawler = $client->request('GET', '/');
        static::assertSame('light', $crawler->filter('html')->attr('data-bs-theme'));
    }

    public function testNouveauThemeParDefaut(): void
    {
        foreach ([null, 'light', 'beta', 'beta light', 'rien'] as $theme) {
            static::assertTrue(
                (new User())
                    ->setUiTheme($theme)
                    ->isUiBeta(),
                (string) $theme,
            );
        }

        static::assertFalse(
            (new User())
                ->setUiTheme('ancien light')
                ->isUiBeta(),
        );
    }

    public function testVisiteurAnonymeAuNouveauTheme(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/login');

        static::assertSame('beta', $crawler->filter('html')->attr('data-ui'));
    }

    public function testJetonInvalideRefuse(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $client->request('POST', '/user/theme', ['mode' => 'light', '_token' => 'faux']);

        static::assertResponseStatusCodeSame(403);
    }

    public function testBasculeBetaConserveLeModeClair(): void
    {
        $user = new User();
        $user->setUiLight(true)->setUiBeta(true);
        static::assertSame('light', $user->getUiTheme());

        $user->setUiBeta(false);
        static::assertSame('ancien light', $user->getUiTheme());
        static::assertFalse($user->isUiBeta());

        $user->setUiLight(false);
        static::assertSame('ancien', $user->getUiTheme());

        $user->setUiLight(true)->setUiBeta(true);
        static::assertSame('light', $user->getUiTheme());

        $user->setUiLight(false);
        static::assertNull($user->getUiTheme());
    }
}
