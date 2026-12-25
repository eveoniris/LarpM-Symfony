<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Contrôleurs sans rôle posé sur la classe (familles de compétence, types de groupe secondaire, droits, chronologie des GN,
 * guide de style, accueil) : chaque action porte son propre rôle, vérifié ici dans les deux sens.
 */
#[Group('functional')]
final class ControleursSansGardeDeClasseTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @return iterable<string, array{string, list<string>, list<string>}> url, rôles refusés, rôles acceptés */
    public static function routes(): iterable
    {
        yield 'liste des familles de compétence' => ['/competenceFamily', ['ROLE_USER', 'ROLE_ORGA'], ['ROLE_REGLE', 'ROLE_SCENARISTE']];
        yield 'ajout de famille de compétence' => ['/competence/family/add', ['ROLE_USER', 'ROLE_SCENARISTE'], ['ROLE_REGLE']];
        yield 'modification de famille de compétence' => ['/competence/family/{famille}/update', ['ROLE_USER', 'ROLE_SCENARISTE'], ['ROLE_REGLE']];
        yield 'détail de famille de compétence' => ['/competence/family/{famille}', [], ['ROLE_USER']];
        yield 'ajout de type de groupe secondaire' => ['/groupeSecondaireType/add', ['ROLE_USER', 'ROLE_REGLE'], ['ROLE_GROUPE_TRANSVERSE', 'ROLE_SCENARISTE']];
        yield 'liste des droits' => ['/rights/list', ['ROLE_USER', 'ROLE_SCENARISTE', 'ROLE_ORGA'], ['ROLE_ADMIN']];
        yield 'guide de style' => ['/design', ['ROLE_USER'], ['ROLE_SCENARISTE', 'ROLE_ORGA', 'ROLE_REGLE', 'ROLE_STOCK']];
    }

    /**
     * @param list<string> $refuses
     * @param list<string> $acceptes
     */
    #[DataProvider('routes')]
    public function testChaqueActionPorteSonRole(string $url, array $refuses, array $acceptes): void
    {
        $url = str_replace('{famille}', (string) CompetenceFamilyFactory::createOne()->getId(), $url);

        $this->client->request('GET', $url);
        static::assertResponseRedirects('/access_denied', message: 'anonyme sur ' . $url);

        foreach ($refuses as $role) {
            $this->client->loginUser(UserFactory::createOne(['roles' => [$role]]));
            $this->client->request('GET', $url);
            static::assertResponseRedirects('/access_denied', message: $role . ' sur ' . $url);
        }

        foreach ($acceptes as $role) {
            $this->client->loginUser(UserFactory::createOne(['roles' => [$role]]));
            $this->client->request('GET', $url);
            static::assertResponseIsSuccessful($role . ' sur ' . $url);
        }
    }

    public function testUneFamilleDeCompetenceInconnueRenvoieALaListe(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_REGLE']]));
        $this->client->request('GET', '/competence/family/999999999');

        static::assertResponseRedirects('/competenceFamily');
    }

    /** Chronologie des GN : réservée au nouveau thème, introuvable pour les comptes revenus à l’ancien. */
    public function testLaChronologieDesGnNeSOuvreQuEnInterfaceBeta(): void
    {
        $this->client->request('GET', '/gn-chronologie');
        static::assertResponseRedirects('/access_denied');

        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER'], 'uiTheme' => 'ancien']));
        $this->client->request('GET', '/gn-chronologie');
        static::assertResponseStatusCodeSame(404);

        $beta = UserFactory::createOne(['roles' => ['ROLE_USER']]);
        $beta->setUiBeta(true);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($beta);
        $this->client->request('GET', '/gn-chronologie');
        static::assertResponseIsSuccessful();
    }

    public function testLAccueilEstPublic(): void
    {
        $this->client->request('GET', '/');

        static::assertResponseIsSuccessful();
    }
}
