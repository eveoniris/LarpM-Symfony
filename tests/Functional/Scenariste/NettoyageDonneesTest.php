<?php

declare(strict_types=1);

namespace App\Tests\Functional\Scenariste;

use App\Tests\Support\NonNull;
use App\Entity\DemandeDonnees;
use App\Entity\DemandeDonneesScenariste;
use App\Entity\User;
use App\Enum\DemandeDonneesType;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Page « nettoyage de données » des scénaristes : chacun ne voit et ne coche que ses lignes.
 */
// @mago-expect lint:too-many-methods
#[Group('functional')]
class NettoyageDonneesTest extends WebTestCase
{
    use NonNull;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function scenariste(): User
    {
        return UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_SCENARISTE']]);
    }

    private function ligne(User $scenariste, string $resume): DemandeDonneesScenariste
    {
        $demande = new DemandeDonnees(DemandeDonneesType::EFFACEMENT_PARTIEL, hash('sha256', $resume), UserFactory::createOne());
        $this->em()->persist($demande);
        $ligne = new DemandeDonneesScenariste($demande, $scenariste, $resume);
        $this->em()->persist($ligne);
        $this->em()->flush();

        return $ligne;
    }

    private function jetonInvalide(): string
    {
        return 'invalide';
    }

    private function jeton(): string
    {
        $this->client->request('GET', '/scenariste/nettoyage-donnees');
        $requete = new Request();
        $requete->setSession($this->client->getRequest()->getSession());
        $container = $this->client->getContainer();
        $container->get('request_stack')->push($requete);

        return $container->get(CsrfTokenManagerInterface::class)->getToken('scenariste_nettoyage')->getValue();
    }

    public function testAnonymeEtJoueurRefuses(): void
    {
        $this->client->request('GET', '/scenariste/nettoyage-donnees');
        static::assertResponseRedirects();

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $this->client->request('GET', '/scenariste/nettoyage-donnees');
        static::assertResponseRedirects('/access_denied');
    }

    public function testScenaristeNeVoitQueSesLignes(): void
    {
        $s1 = $this->scenariste();
        $s2 = $this->scenariste();
        $mienne = $this->ligne($s1, 'personnage(s) : #1 Conan ; groupe(s) : Les Loups');
        $autre = $this->ligne($s2, 'personnage(s) : #2 Valeria ; groupe(s) : Les Ours');
        $this->client->loginUser($s1);

        $this->client->request('GET', '/scenariste/nettoyage-donnees');

        static::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        static::assertStringContainsString($mienne->getDemande()->getReference(), $html);
        static::assertStringContainsString('Les Loups', $html);
        static::assertStringNotContainsString($autre->getDemande()->getReference(), $html);
        static::assertStringNotContainsString('Les Ours', $html);
    }

    public function testCocherFait(): void
    {
        $s1 = $this->scenariste();
        $ligne = $this->ligne($s1, 'personnage(s) : #1 Conan ; groupe(s) : aucun');
        $this->client->loginUser($s1);

        $this->client->request('POST', '/scenariste/nettoyage-donnees/' . $ligne->getId() . '/fait', ['_token' => $this->jeton()]);

        static::assertResponseRedirects('/scenariste/nettoyage-donnees');
        $this->em()->clear();
        static::assertNotNull(self::nonNull($this->em()->find(DemandeDonneesScenariste::class, $ligne->getId()))->getNettoyageFaitLe());
        $this->client->followRedirect();
        static::assertStringContainsString('Déjà faits', (string) $this->client->getResponse()->getContent());
    }

    public function testUnAutreScenaristeNePeutPasCocher(): void
    {
        $s1 = $this->scenariste();
        $s2 = $this->scenariste();
        $ligne = $this->ligne($s1, 'personnage(s) : #1 Conan ; groupe(s) : aucun');
        $this->client->loginUser($s2);

        $this->client->request('POST', '/scenariste/nettoyage-donnees/' . $ligne->getId() . '/fait', ['_token' => $this->jeton()]);

        static::assertResponseStatusCodeSame(403);
        $this->em()->clear();
        static::assertNull(self::nonNull($this->em()->find(DemandeDonneesScenariste::class, $ligne->getId()))->getNettoyageFaitLe());
    }

    public function testCsrfInvalideRejete(): void
    {
        $s1 = $this->scenariste();
        $ligne = $this->ligne($s1, 'personnage(s) : #1 Conan ; groupe(s) : aucun');
        $this->client->loginUser($s1);

        $this->client->request('POST', '/scenariste/nettoyage-donnees/' . $ligne->getId() . '/fait', ['_token' => $this->jetonInvalide()]);

        static::assertResponseStatusCodeSame(403);
        $this->em()->clear();
        static::assertNull(self::nonNull($this->em()->find(DemandeDonneesScenariste::class, $ligne->getId()))->getNettoyageFaitLe());
    }
}
