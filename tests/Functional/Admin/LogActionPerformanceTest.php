<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\LogAction;
use App\Enum\LogActionType;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use App\Repository\LogActionRepository;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Le journal d'actions ne coûte pas une requête par ligne et ne cherche dans les données JSON qu'à la demande.
 */
#[Group('functional')]
class LogActionPerformanceTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testLeNombreDeRequetesNeDependPasDuNombreDeLignes(): void
    {
        $this->creerLogs('xp_add', 2);
        $this->creerLogs('xp_use', 8);
        $this->connecterAdmin();

        $petit = $this->compterRequetes('/admin/action/logs?typeAction=xp_add');
        $grand = $this->compterRequetes('/admin/action/logs?typeAction=xp_use');

        // sans lignes affichées, l'égalité serait vraie à vide
        static::assertCount(8, $this->client->getCrawler()->filter('td:contains("marqueur-xp_use")'));
        static::assertSame($petit, $grand);
    }

    public function testLaRechercheParDefautIgnoreLesDonneesJson(): void
    {
        $auteur = $this->creerLogs('xp_report', 1)[0];
        $this->connecterAdmin();
        $url = '/admin/action/logs?typeAction=xp_report&q=';

        $crawler = $this->client->request('GET', $url . 'marqueur-xp_report&t=*');
        static::assertResponseIsSuccessful();
        static::assertCount(0, $crawler->filter('td:contains("marqueur-xp_report")'));

        $colonne = LogActionRepository::getEntityAlias() . '.data';
        $crawler = $this->client->request('GET', $url . 'marqueur-xp_report&t=' . $colonne);
        static::assertResponseIsSuccessful();
        static::assertCount(1, $crawler->filter('td:contains("marqueur-xp_report")'));

        $crawler = $this->client->request('GET', $url . urlencode((string) $auteur) . '&t=*');
        static::assertResponseIsSuccessful();
        static::assertCount(1, $crawler->filter('td:contains("marqueur-xp_report")'));
    }

    /** @return list<string> noms des auteurs, un par ligne de journal */
    private function creerLogs(string $type, int $nombre): array
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $auteurs = [];

        for ($i = 0; $i < $nombre; ++$i) {
            $auteur = UserFactory::createOne();
            $cible = UserFactory::createOne();

            $log = new LogAction();
            $log->setType(LogActionType::from($type));
            $log->setDate(new DateTime());
            $log->setUser($em->getReference($auteur::class, $auteur->getId()));
            $log->setData(['note' => 'marqueur-' . $type, 'user_id' => $cible->getId()]);
            $em->persist($log);
            $auteurs[] = (string) $auteur->getUsername();
        }
        $em->flush();

        return $auteurs;
    }

    private function connecterAdmin(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN'], 'uiTheme' => 'ancien']));
    }

    private function compterRequetes(string $url): int
    {
        $this->client->request('GET', $url); // échauffement : le second appel redémarre le noyau
        $this->client->enableProfiler();
        $this->client->request('GET', $url);
        static::assertResponseIsSuccessful();
        $profile = $this->client->getProfile();
        static::assertNotFalse($profile, 'Profiler indisponible.');
        static::assertNotNull($profile);

        $collecteur = $profile->getCollector('db');
        static::assertInstanceOf(DoctrineDataCollector::class, $collecteur);

        return $collecteur->getQueryCount();
    }
}
