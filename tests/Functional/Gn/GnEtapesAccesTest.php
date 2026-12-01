<?php

declare(strict_types=1);

namespace App\Tests\Functional\Gn;

use App\Entity\GnTimelineStep;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Étapes de la chronologie d'un GN : réservées aux administrateurs ; suppression et exécution exigent le jeton du formulaire.
 */
#[Group('functional')]
final class GnEtapesAccesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private GnTimelineStep $etape;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->etape = (new GnTimelineStep())
            ->setGn(GnFactory::createOne())
            ->setLibelle('Ouverture des inscriptions')
            ->setDatePrevue(new DateTimeImmutable('+1 month'));
        $this->em->persist($this->etape);
        $this->em->flush();
    }

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'étapes du GN' => ['/gn/{gn}/etapes'];
        yield 'modification d\'étape' => ['/gn/etape/{etape}/update'];
    }

    #[DataProvider('pages')]
    public function testLaPageEstReserveeAuxAdministrateurs(string $url): void
    {
        $url = strtr($url, [
            '{gn}' => (string) $this->etape->getGn()?->getId(),
            '{etape}' => (string) $this->etape->getId(),
        ]);

        foreach (['ROLE_USER', 'ROLE_ORGA', 'ROLE_SCENARISTE'] as $role) {
            $this->client->loginUser(UserFactory::createOne(['roles' => [$role]]));
            $this->client->request('GET', $url);
            static::assertResponseRedirects('/access_denied', message: $role . ' sur ' . $url);
        }

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
        $this->client->request('GET', $url);
        static::assertResponseIsSuccessful();
    }

    /** @return iterable<string, array{string}> */
    public static function actions(): iterable
    {
        yield 'suppression' => ['delete'];
        yield 'exécution' => ['execute'];
    }

    #[DataProvider('actions')]
    public function testLActionRefuseLeLienEtLEnvoiSansJeton(string $action): void
    {
        $url = '/gn/etape/' . (string) $this->etape->getId() . '/' . $action;
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        $this->client->request('GET', $url);
        static::assertResponseStatusCodeSame(405);

        $this->client->request('POST', $url);
        static::assertResponseRedirects('/gn/' . (string) $this->etape->getGn()?->getId() . '/etapes');
        $this->em->clear();
        $etape = $this->em->find(GnTimelineStep::class, $this->etape->getId());
        static::assertNotNull($etape);
        static::assertNull($etape->getExecutedAt(), 'étape non exécutée');
    }

    public function testLeFormulaireDeLaListeSupprimeLEtape(): void
    {
        $id = $this->etape->getId();
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        $crawler = $this->client->request('GET', '/gn/' . (string) $this->etape->getGn()?->getId() . '/etapes');
        $this->client->submit($crawler->filter('form[action="/gn/etape/' . (string) $id . '/delete"]')->form());

        static::assertResponseRedirects();
        $this->em->clear();
        static::assertNull($this->em->find(GnTimelineStep::class, $id));
    }
}
